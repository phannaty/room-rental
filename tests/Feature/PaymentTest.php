<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\Role;
use App\Models\Account;
use App\Models\DepositEntry;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\User;
use App\Support\InvoiceMaker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use LogicException;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    private Account $account;

    private User $owner;

    private Lease $lease;

    private Invoice $invoice;

    /** One unpaid invoice of 50 USD, or 200,000 riel at 4000. Due on 6 February. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 03:00:00');
        [$this->account, $this->owner] = $this->business();
        DB::table('accounts')->update(['exchange_rate' => 4000]);
        $this->account->refresh();
        $this->lease = $this->lease($this->account, start: true);
        $this->invoice = $this->within($this->account, function () {
            app(InvoiceMaker::class)->makeAll($this->lease);

            return Invoice::sole();
        });
        $this->actingAs($this->owner);
    }

    public function test_an_invoice_can_be_paid_in_parts_and_in_both_currencies(): void
    {
        $this->pay(['amount' => '20'])->assertRedirect()->assertSessionHasNoErrors();
        $this->page()->assertInertia(fn (Page $page) => $page->where('invoice.status', 'part')->where('invoice.left', ['usd' => 3000, 'khr' => 120000]));

        $this->pay(['amount' => '120,100', 'currency' => 'KHR'])->assertSessionHasErrors('amount');
        $this->pay(['amount' => '១២០០០០', 'currency' => 'KHR'])->assertRedirect()->assertSessionHasNoErrors();
        $this->page()->assertInertia(fn (Page $page) => $page->where('invoice.status', 'paid')->where('invoice.left', ['usd' => 0, 'khr' => 0])->has('payments', 2));
        $this->pay(['amount' => '1'])->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('payments', 2);
    }

    /** 50 dollars at 4,103 is 205,150 riel, but the invoice says 205,200. Both must finish it. */
    public function test_the_rounded_riel_total_pays_the_invoice(): void
    {
        foreach ([4103, 4099, 4051] as $rate) {
            DB::table('payments')->delete();
            DB::table('invoices')->update(['exchange_rate' => $rate, 'total_khr' => (int) round(50 * $rate, -2)]);
            $total = $this->within($this->account, fn () => Invoice::sole()->total_khr);
            $this->pay(['amount' => (string) $total, 'currency' => 'KHR'])->assertSessionHasNoErrors();
            $this->page()->assertInertia(fn (Page $page) => $page->where('invoice.status', 'paid'));
            $this->get('/debts')->assertInertia(fn (Page $page) => $page->has('invoices', 0));
        }
    }

    public function test_a_payment_must_be_a_real_amount_on_a_past_day(): void
    {
        $this->pay(['amount' => '0'])->assertSessionHasErrors('amount');
        $this->pay(['amount' => '-5'])->assertSessionHasErrors('amount');
        $this->pay(['amount' => '50.01'])->assertSessionHasErrors('amount');
        $this->pay(['paid_on' => '2027-02-02'])->assertSessionHasErrors('paid_on');
        $this->pay(['method' => 'gift'])->assertSessionHasErrors('method');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_khqr_is_confirmed_by_hand_with_the_bank_number(): void
    {
        $this->pay(['method' => 'khqr'])->assertSessionHasErrors(['reference', 'checked']);
        $this->pay(['method' => 'khqr', 'reference' => 'FT123'])->assertSessionHasErrors('checked');
        $khqr = ['method' => 'khqr', 'amount' => '10', 'checked' => true];
        $this->pay([...$khqr, 'reference' => ' ft123 '])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payments', ['reference' => 'FT123', 'method' => 'khqr', 'created_by' => $this->owner->id]);

        // The same bank number twice is a mistake, unless staff say it is one transfer.
        $this->pay([...$khqr, 'reference' => 'FT123'])->assertSessionHasErrors('same_transfer');
        $this->pay([...$khqr, 'reference' => 'FT123', 'same_transfer' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payments', 2);
    }

    public function test_a_payment_from_the_deposit_changes_both_and_is_undone_together(): void
    {
        $this->pay(['method' => 'deposit'])->assertSessionHasErrors('amount'); // no deposit yet
        $this->post("/leases/{$this->lease->ulid}/deposits", ['type' => 'received', 'amount' => '30', 'currency' => 'USD', 'happened_on' => '2027-02-01'])->assertSessionHasNoErrors();
        $this->pay(['method' => 'deposit', 'amount' => '31'])->assertSessionHasErrors('amount');
        $this->pay(['method' => 'deposit', 'amount' => '30'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, $this->held());

        $entry = $this->within($this->account, fn () => DepositEntry::where('type', 'deducted')->sole());
        $this->post("/deposits/{$entry->ulid}/void", ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post('/payments/'.$this->payment()->ulid.'/void', ['reason' => 'Wrong'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(3000, $this->held());
        $this->page()->assertInertia(fn (Page $page) => $page->where('invoice.status', 'unpaid')->where('payments.0.void_reason', 'Wrong'));
    }

    public function test_payments_are_never_changed_and_keep_who_and_why(): void
    {
        $this->pay();
        $payment = $this->payment();
        $this->post("/invoices/{$this->invoice->ulid}/void", ['reason' => 'x'])->assertSessionHasErrors('reason');

        $this->post("/payments/{$payment->ulid}/void", [])->assertSessionHasErrors('reason');
        $this->post("/payments/{$payment->ulid}/void", ['reason' => 'Not received'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post("/payments/{$payment->ulid}/void", ['reason' => 'Again'])->assertSessionHasErrors('reason');
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'voided_by' => $this->owner->id, 'void_reason' => 'Not received']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.voided']);

        $this->post("/invoices/{$this->invoice->ulid}/void", ['reason' => 'x'])->assertRedirect()->assertSessionHasNoErrors();
        $this->pay()->assertSessionHasErrors('amount'); // a voided invoice takes no money

        $this->expectException(LogicException::class);
        $this->within($this->account, fn () => $payment->fresh()->update(['amount' => 1]));
    }

    public function test_the_debt_list_shows_what_is_left_and_what_is_late(): void
    {
        $this->pay(['amount' => '10']);
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('owed', ['count' => 1, 'overdue' => 0, 'usd' => 4000, 'khr' => 160000]));
        $this->travelTo('2027-02-06 03:00:00');
        $this->get('/debts')->assertInertia(fn (Page $page) => $page->where('invoices.0.status', 'part'));
        $this->travelTo('2027-02-06 18:00:00'); // already 7 February in Phnom Penh
        $this->get('/debts')->assertInertia(fn (Page $page) => $page->where('invoices.0.status', 'overdue')->where('summary.overdue', 1));

        $this->pay(['amount' => '40']);
        $this->get('/debts')->assertInertia(fn (Page $page) => $page->has('invoices', 0)->where('summary.count', 0));
    }

    public function test_caretakers_see_no_payments_or_debts(): void
    {
        $this->pay();
        Storage::fake('local');
        $payment = $this->payment();
        $caretaker = $this->member($this->account, Role::Caretaker);
        $building = $this->within($this->account, fn () => $this->lease->room->building);
        $this->within($this->account, fn () => $building->caretakers()->attach($caretaker->id, ['account_id' => $this->account->id]));
        $this->actingAs($caretaker);

        $this->get('/')->assertInertia(fn (Page $page) => $page->has('buildings', 1)->where('owed', null));
        $this->get('/debts')->assertForbidden();
        $this->get('/khqr/USD')->assertForbidden();
        $this->pay()->assertForbidden();
        $this->post("/payments/{$payment->ulid}/void", ['reason' => 'x'])->assertForbidden();
        $this->post("/invoices/{$this->invoice->ulid}/telegram")->assertForbidden();
    }

    public function test_only_an_owner_changes_the_khqr_picture(): void
    {
        Storage::fake('local');
        $this->get('/khqr/USD')->assertNotFound();
        $this->get('/khqr/EUR')->assertNotFound();
        $this->post('/khqr/USD', ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHasErrors('file');
        $this->post('/khqr/USD', ['file' => UploadedFile::fake()->image('qr.png')])->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/khqr/USD')->assertOk();
        $this->page()->assertInertia(fn (Page $page) => $page->where('khqr', ['USD']));
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.khqr_changed']);

        $this->post('/khqr/USD', ['file' => UploadedFile::fake()->image('new.png')]);
        $this->assertCount(1, Storage::disk('local')->allFiles()); // the old picture is gone

        $this->actingAs($this->member($this->account, Role::Manager));
        $this->get('/khqr/USD')->assertOk();
        $this->post('/khqr/USD', ['file' => UploadedFile::fake()->image('qr.png')])->assertForbidden();
        $this->delete('/khqr/USD')->assertForbidden();

        $this->actingAs($this->owner)->delete('/khqr/USD')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    private function pay(array $changes = [])
    {
        return $this->post("/invoices/{$this->invoice->ulid}/payments", [...['method' => 'cash', 'amount' => '50', 'currency' => 'USD', 'paid_on' => '2027-02-01'], ...$changes]);
    }

    private function page()
    {
        return $this->get("/invoices/{$this->invoice->ulid}");
    }

    private function payment(): Payment
    {
        return $this->within($this->account, fn () => Payment::latest('id')->first());
    }

    private function held(): int
    {
        return $this->within($this->account, fn () => $this->lease->depositBalance()[Currency::USD->value] ?? 0);
    }
}
