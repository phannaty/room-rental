<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\MeterType;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\User;
use App\Support\InvoiceMaker;
use App\Support\InvoiceMessage;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** Rent is 50 USD a month and 4000 riel is 1 dollar. */
class AdvanceTest extends TestCase
{
    private Account $account;

    private User $owner;

    private Lease $lease;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-05 03:00:00');
        [$this->account, $this->owner] = $this->business();
        DB::table('accounts')->update(['exchange_rate' => 4000]);
        $this->account->refresh();
        $this->lease = $this->lease($this->account, start: true);
        $this->actingAs($this->owner);
    }

    public function test_an_advance_pays_the_next_invoices_until_it_is_used_up(): void
    {
        $this->add('120');
        $this->bill('2027-02-01');
        $this->assertSame(['USD' => 7000], $this->left());
        $this->bill('2027-04-01'); // February and March together
        $this->assertSame(['USD' => 0], $this->left());

        $invoices = $this->invoices();
        $this->assertSame([true, true, false], $invoices->map->isPaid()->all());
        $this->assertSame(['usd' => 3000, 'khr' => 120000], $this->within($this->account, fn () => $invoices[2]->remaining()));
        $this->assertDatabaseHas('payments', ['method' => 'advance', 'amount' => 2000, 'paid_on' => '2027-04-01', 'created_by' => $this->owner->id]);
        $this->assertDatabaseCount('payments', 3);
        $this->get("/leases/{$this->lease->ulid}")->assertInertia(fn (Page $page) => $page->has('advances', 4)->where('advance_balance.USD', 0)->where('advances.0.type', 'used'));
    }

    public function test_it_pays_old_invoices_first_and_riel_can_pay_dollars(): void
    {
        $this->bill('2027-03-01'); // January and February, not paid
        $this->add('240,000', ['currency' => 'KHR']); // 60 USD
        $this->assertSame([true, false], $this->invoices()->map->isPaid()->all());
        $this->assertSame(['usd' => 4000, 'khr' => 160000], $this->within($this->account, fn () => $this->invoices()[1]->remaining()));

        $this->add('50');
        $this->assertTrue($this->invoices()[1]->isPaid());
        $this->assertSame(['KHR' => 0, 'USD' => 1000], $this->left());
    }

    public function test_both_currencies_together_pay_an_invoice_with_meters_exactly(): void
    {
        $this->within($this->account, function () {
            $this->lease->room->building->changePrice(MeterType::Electricity, 1000, Currency::KHR);
            $this->lease->readings()->create(['type' => 'electricity', 'value' => 100, 'read_on' => '2027-01-01', 'is_start' => true]);
            $this->lease->readings()->create(['type' => 'electricity', 'value' => 133, 'read_on' => '2027-01-31']);
        });
        $this->add('50');
        $this->add('40000', ['currency' => 'KHR']);
        $this->bill('2027-02-01'); // 50 USD + 33,000 riel
        $this->assertTrue($this->invoices()[0]->isPaid());
        $this->assertSame(['KHR' => 7000, 'USD' => 0], $this->left());
    }

    public function test_voiding_a_wrong_invoice_puts_the_money_back_and_the_new_one_uses_it(): void
    {
        $this->add('120');
        $this->bill('2027-02-01');
        $wrong = $this->invoices()[0];
        $this->post("/invoices/{$wrong->ulid}/void", ['reason' => 'Wrong'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['USD' => 12000], $this->left());
        $this->assertSame(0, DB::table('payments')->whereNull('voided_at')->count());

        $this->bill('2027-02-01');
        $this->assertSame(['USD' => 7000], $this->left());

        // The older invoice cannot be voided, and then its payment stays.
        $this->bill('2027-03-01');
        $this->post("/invoices/{$this->invoices()[0]->ulid}/void", ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->assertSame(['USD' => 2000], $this->left());
    }

    public function test_an_invoice_with_other_money_is_not_voided(): void
    {
        $this->add('20');
        $this->bill('2027-02-01');
        $invoice = $this->invoices()[0];
        $this->post("/invoices/{$invoice->ulid}/payments", ['method' => 'cash', 'currency' => 'USD', 'amount' => '30', 'paid_on' => '2027-02-01'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post("/invoices/{$invoice->ulid}/void", ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->assertSame(['USD' => 0], $this->left());
    }

    public function test_voiding_the_payment_puts_the_money_back(): void
    {
        $this->add('50');
        $this->bill('2027-02-01');
        $this->post('/payments/'.DB::table('payments')->value('ulid').'/void', ['reason' => 'Paid in cash'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['USD' => 5000], $this->left());
        $this->assertFalse($this->invoices()[0]->isPaid());
    }

    public function test_used_money_cannot_be_voided_or_refunded(): void
    {
        $this->add('60');
        $this->bill('2027-02-01');
        [$received, $used] = DB::table('advance_entries')->orderBy('id')->pluck('ulid');
        $this->post("/advances/{$received}/void", ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post("/advances/{$used}/void", ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->send('10.01', ['type' => 'refunded'])->assertSessionHasErrors('amount');
        $this->send('10', ['type' => 'refunded'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['USD' => 0], $this->left());

        $refund = DB::table('advance_entries')->where('type', 'refunded')->value('ulid');
        $this->post("/advances/{$refund}/void", ['reason' => 'Not given'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post("/advances/{$refund}/void", ['reason' => 'Again'])->assertSessionHasErrors('reason');
        $this->assertSame(['USD' => 1000], $this->left());
    }

    public function test_wrong_input_is_refused(): void
    {
        foreach ([
            'type' => ['type' => 'used'], 'method' => ['method' => 'advance'], 'happened_on' => ['happened_on' => '2027-01-06'],
            'reference' => ['method' => 'khqr', 'checked' => true], 'checked' => ['method' => 'khqr', 'reference' => 'A1'], 'currency' => ['currency' => 'EUR'],
        ] as $field => $change) {
            $this->send('10', $change)->assertSessionHasErrors($field);
        }
        $this->send('0')->assertSessionHasErrors('amount');
        DB::table('accounts')->update(['exchange_rate' => null]);
        $this->send('10')->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('advance_entries', 0);
    }

    public function test_one_bank_transfer_is_not_counted_twice(): void
    {
        $khqr = ['method' => 'khqr', 'reference' => 'ab12', 'checked' => true];
        $this->add('10', $khqr);
        $this->send('10', $khqr)->assertSessionHasErrors('same_transfer');
        $this->bill('2027-02-01');
        $url = "/invoices/{$this->invoices()[0]->ulid}/payments";
        $pay = ['currency' => 'USD', 'amount' => '5', 'paid_on' => '2027-02-01'];
        $this->post($url, [...$khqr, ...$pay])->assertSessionHasErrors('same_transfer');
        $this->post($url, [...$khqr, ...$pay, 'same_transfer' => true])->assertRedirect()->assertSessionHasNoErrors();
        // Staff cannot choose "from an advance" by hand.
        $this->post($url, [...$pay, 'method' => 'advance'])->assertSessionHasErrors('method');
    }

    public function test_a_draft_keeps_its_advance_and_an_ended_lease_only_refunds(): void
    {
        $draft = $this->lease($this->account, number: '102');
        $this->post("/leases/{$draft->ulid}/advances", $this->form('30'))->assertRedirect()->assertSessionHasNoErrors();
        $this->delete("/leases/{$draft->ulid}")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leases', ['id' => $draft->id, 'status' => 'ended']);

        $this->get('/')->assertInertia(fn (Page $page) => $page->where('dashboard.advances.count', 1)->where('dashboard.advances.leases.0.held', [['amount' => 3000, 'currency' => 'USD']])->where('dashboard.deposits.count', 0));
        $this->post("/leases/{$draft->ulid}/advances", $this->form('5'))->assertSessionHasErrors('type');
        $this->post("/leases/{$draft->ulid}/advances", $this->form('30', ['type' => 'refunded']))->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('dashboard.advances.count', 0));
    }

    public function test_reports_count_the_money_once_when_it_comes_in(): void
    {
        $this->add('120');
        $this->bill('2027-02-01');
        $this->bill('2027-03-01');
        $this->send('15', ['type' => 'refunded', 'happened_on' => '2027-03-01'])->assertRedirect()->assertSessionHasNoErrors();

        $this->report('2027-01', fn (Page $page) => $page->where('summary.received.usd', 12000)->where('summary.received.cash.usd', 12000)->where('summary.received.early.usd', 12000)->where('summary.profit', ['usd' => 12000, 'khr' => 480000]));
        $this->report('2027-02', fn (Page $page) => $page->where('summary.received.usd', 0)->where('summary.advance.usd', 5000)->where('summary.profit.usd', 0)->where('summary.owed.count', 0));
        $this->report('2027-03', fn (Page $page) => $page->where('summary.refunded.usd', 1500)->where('summary.advance.usd', 5000)->where('summary.profit', ['usd' => -1500, 'khr' => -60000]));
        $this->get('/report/download?month=2027-03')->assertOk();
        $this->get('/')->assertInertia(fn (Page $page) => $page
            ->where('dashboard.received.3.usd', 12000)->where('dashboard.received.3.count', 1)->where('dashboard.received.4.usd', 0)
            ->has('dashboard.payments', 1)->where('dashboard.payments.0.lease', $this->lease->ulid));
    }

    public function test_the_renter_sees_the_advance_in_the_message(): void
    {
        $this->add('70');
        $this->bill('2027-02-01');
        $text = fn () => $this->within($this->account, fn () => InvoiceMessage::text(Invoice::latest('id')->first(), $this->account));
        $this->assertStringContainsString(__('messages.tg_advance', [], $this->account->language).' $50', $text());
        $this->assertStringContainsString(__('messages.tg_advance_left', [], $this->account->language).' $20', $text());
        $this->bill('2027-03-01');
        $this->assertStringContainsString('$30', $text());
        $this->assertStringNotContainsString(__('messages.tg_advance_left', [], $this->account->language), $text());
    }

    public function test_caretakers_see_and_do_nothing_with_advances(): void
    {
        $this->add('70');
        $entry = DB::table('advance_entries')->value('ulid');
        $caretaker = $this->member($this->account, Role::Caretaker);
        $this->within($this->account, fn () => $this->lease->room->building->caretakers()->attach($caretaker, ['account_id' => $this->account->id]));
        $this->actingAs($caretaker)->get("/leases/{$this->lease->ulid}")->assertInertia(fn (Page $page) => $page->has('advances', 0)->missing('advance_balance.USD'));
        $this->send('1')->assertForbidden();
        $this->post("/advances/{$entry}/void", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->member($this->account, Role::Manager));
        $this->add('1');
    }

    private function form(string $amount, array $change = []): array
    {
        return [...['type' => 'received', 'method' => 'cash', 'currency' => 'USD', 'amount' => $amount, 'happened_on' => '2027-01-05'], ...$change];
    }

    private function send(string $amount, array $change = [])
    {
        return $this->post("/leases/{$this->lease->ulid}/advances", $this->form($amount, $change));
    }

    private function add(string $amount, array $change = []): void
    {
        $this->send($amount, $change)->assertRedirect()->assertSessionHasNoErrors();
    }

    /** Make every invoice that is ready on this day. */
    private function bill(string $day): void
    {
        $this->travelTo($day.' 03:00:00');
        $this->within($this->account, fn () => app(InvoiceMaker::class)->makeAll($this->lease));
    }

    /** Valid invoices, the oldest first, with what is paid. */
    private function invoices()
    {
        return $this->within($this->account, fn () => Invoice::valid()->withPaid()->orderBy('period_from')->get());
    }

    private function left(): array
    {
        $left = $this->within($this->account, fn () => $this->lease->advanceBalance());
        ksort($left);

        return $left;
    }

    private function report(string $month, callable $check): void
    {
        $this->get("/report?month={$month}")->assertInertia($check);
    }
}
