<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Account;
use App\Models\Building;
use App\Models\Expense;
use App\Models\User;
use App\Support\InvoiceMaker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use LogicException;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    private Account $account;

    private User $owner;

    private Building $house;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-10 03:00:00');
        [$this->account, $this->owner] = $this->business();
        $this->rate(4000);
        $this->house = $this->building($this->account);
        $this->actingAs($this->owner);
    }

    public function test_expenses_are_added_up_by_type_and_keep_their_own_rate(): void
    {
        $this->add(['amount' => '12.50'])->assertRedirect('/expenses?month=2027-02')->assertSessionHasNoErrors();
        $this->rate(4100);
        $this->add(['amount' => '41,000', 'currency' => 'KHR']);
        $this->add(['type' => 'salary', 'building' => '', 'amount' => '100', 'paid_on' => '2027-02-01']);
        $this->add(['amount' => '7', 'paid_on' => '2027-01-31'])->assertRedirect('/expenses?month=2027-01');

        $this->get('/expenses')->assertInertia(fn (Page $page) => $page->component('Expenses')
            ->where('month', '2027-02')->has('expenses', 3)->where('expenses.2.building', null)->where('expenses.0.building', 'House A')
            ->where('summary.usd', 11250)->where('summary.khr', 41000)->where('summary.worth.usd', 12250)
            ->where('summary.parts', [['type' => 'repair', 'usd' => 1250, 'khr' => 41000], ['type' => 'salary', 'usd' => 10000, 'khr' => 0]]));
        $this->get("/expenses?building={$this->house->ulid}")->assertInertia(fn (Page $page) => $page->has('expenses', 2)->where('summary.worth.usd', 2250));
        $this->assertDatabaseHas('expenses', ['amount' => 1250, 'exchange_rate' => 4000, 'value' => 5000000, 'created_by' => $this->owner->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'expense.created', 'label' => 'House A']);
    }

    public function test_wrong_input_is_refused(): void
    {
        [$other] = $this->business('Other');
        foreach ([
            'amount' => ['amount' => '0'], 'paid_on' => ['paid_on' => '2027-02-11'], 'type' => ['type' => 'x'], 'note' => ['type' => 'other'],
            'building' => ['building' => $this->building($other)->ulid], 'currency' => ['currency' => 'EUR'],
            'receipt' => ['receipt' => UploadedFile::fake()->create('x.html', 1, 'text/html')],
        ] as $field => $change) {
            $this->add($change)->assertSessionHasErrors($field);
        }
        $this->rate(null);
        $this->add()->assertSessionHasErrors('amount');
        $this->get('/expenses')->assertInertia(fn (Page $page) => $page->where('has_rate', false));
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_an_expense_is_voided_once_and_never_changed(): void
    {
        $this->add();
        $expense = $this->expense();
        $this->post("/expenses/{$expense->ulid}/void", [])->assertSessionHasErrors('reason');
        $this->post("/expenses/{$expense->ulid}/void", ['reason' => 'Twice'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post("/expenses/{$expense->ulid}/void", ['reason' => 'Again'])->assertSessionHasErrors('reason');
        $this->get('/expenses')->assertInertia(fn (Page $page) => $page->where('summary.count', 0)->where('expenses.0.void_reason', 'Twice'));
        $this->assertDatabaseHas('expenses', ['id' => $expense->id, 'voided_by' => $this->owner->id]);

        $this->expectException(LogicException::class);
        $this->within($this->account, fn () => $this->expense()->update(['amount' => 1]));
    }

    public function test_a_receipt_is_private_and_every_opening_is_logged(): void
    {
        Storage::fake('local');
        $this->add(['receipt' => UploadedFile::fake()->image('r.jpg')])->assertSessionHasNoErrors();
        $expense = $this->expense();
        Storage::disk('local')->assertExists($expense->receipt_path);
        $this->assertStringStartsWith("accounts/{$this->account->id}/receipts/", $expense->receipt_path);
        $this->get('/expenses')->assertInertia(fn (Page $page) => $page->where('expenses.0.receipt', true)->missing('expenses.0.receipt_path'));
        $this->get("/expenses/{$expense->ulid}/receipt")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertDatabaseHas('audit_logs', ['action' => 'expense.opened', 'user_id' => $this->owner->id]);

        $this->add();
        $this->get('/expenses/'.$this->expense()->ulid.'/receipt')->assertNotFound();
    }

    public function test_managers_can_use_it_and_caretakers_cannot(): void
    {
        $this->add();
        $expense = $this->expense();
        $caretaker = $this->member($this->account, Role::Caretaker);
        $this->within($this->account, fn () => $this->house->caretakers()->attach($caretaker, ['account_id' => $this->account->id]));

        $this->actingAs($caretaker)->get('/expenses')->assertForbidden();
        $this->add()->assertForbidden();
        $this->post("/expenses/{$expense->ulid}/void", ['reason' => 'x'])->assertForbidden();
        $this->get("/expenses/{$expense->ulid}/receipt")->assertForbidden();

        $this->actingAs($this->member($this->account, Role::Manager))->get('/expenses')->assertOk();
        $this->add()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('expenses', 2);
    }

    public function test_a_building_with_expenses_cannot_be_deleted(): void
    {
        $this->add();
        $this->post('/expenses/'.$this->expense()->ulid.'/void', ['reason' => 'x']);
        $this->get("/buildings/{$this->house->ulid}/edit")->assertInertia(fn (Page $page) => $page->where('building.can_delete', false));
        $this->delete("/buildings/{$this->house->ulid}")->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('buildings', ['id' => $this->house->id]);
    }

    /** 50 USD rent for January: 20 in cash, 30 from the deposit. 10 more is kept for damage. */
    public function test_profit_is_money_received_and_kept_minus_expenses(): void
    {
        $lease = $this->lease($this->account, start: true);
        $this->within($this->account, fn () => app(InvoiceMaker::class)->makeAll($lease));
        $invoice = DB::table('invoices')->value('ulid');
        $this->post("/leases/{$lease->ulid}/deposits", ['type' => 'received', 'amount' => '100', 'currency' => 'USD', 'happened_on' => '2027-01-01'])->assertRedirect()->assertSessionHasNoErrors();
        foreach (['cash' => '20', 'deposit' => '30'] as $method => $amount) {
            $this->post("/invoices/{$invoice}/payments", ['method' => $method, 'currency' => 'USD', 'amount' => $amount, 'paid_on' => '2027-02-10'])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post("/leases/{$lease->ulid}/deposits", ['type' => 'deducted', 'amount' => '10', 'currency' => 'USD', 'happened_on' => '2027-02-10', 'note' => 'Door'])->assertRedirect()->assertSessionHasNoErrors();
        $this->add(['amount' => '15']);
        $this->add(['amount' => '20000', 'currency' => 'KHR', 'building' => '']);

        $this->get('/report?month=2027-02')->assertInertia(fn (Page $page) => $page
            ->where('summary.received.worth.usd', 2000)->where('summary.kept', ['usd' => 4000, 'khr' => 0, 'worth' => ['usd' => 4000, 'khr' => 160000]])
            ->where('summary.expenses.worth.usd', 2000)->where('summary.profit', ['usd' => 4000, 'khr' => 160000]));
        $this->get("/report?month=2027-02&building={$this->house->ulid}")->assertInertia(fn (Page $page) => $page->where('summary.profit.usd', 4500));

        // A new rate does not change old numbers. A big expense makes a loss.
        $this->rate(5000);
        $this->get('/report?month=2027-02')->assertInertia(fn (Page $page) => $page->where('summary.profit', ['usd' => 4000, 'khr' => 160000]));
        $this->add(['amount' => '100.55']);
        $this->get('/report?month=2027-02')->assertInertia(fn (Page $page) => $page->where('summary.profit.usd', -6055));
        $this->get('/report/download?month=2027-02')->assertOk();
    }

    public function test_the_report_works_without_an_exchange_rate(): void
    {
        $this->rate(null);
        $this->get('/report?month=2027-02')->assertInertia(fn (Page $page) => $page->where('summary.profit', ['usd' => 0, 'khr' => 0]));
        $lease = $this->lease($this->account, start: true);
        foreach (['received', 'deducted'] as $type) {
            $this->post("/leases/{$lease->ulid}/deposits", ['type' => $type, 'amount' => '10', 'currency' => 'USD', 'happened_on' => '2027-02-10', 'note' => 'Door'])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->get('/report?month=2027-02')->assertInertia(fn (Page $page) => $page->where('summary.profit', null)->where('summary.kept.usd', 1000));
        $this->get('/report/download?month=2027-02')->assertOk();
    }

    private function add(array $change = [])
    {
        return $this->post('/expenses', [...['type' => 'repair', 'building' => $this->house->ulid, 'currency' => 'USD', 'amount' => '5', 'paid_on' => '2027-02-10', 'note' => ''], ...$change]);
    }

    /** The newest one. */
    private function expense(): Expense
    {
        return $this->within($this->account, fn () => Expense::orderByDesc('id')->firstOrFail());
    }

    private function rate(?int $rate): void
    {
        DB::table('accounts')->where('id', $this->account->id)->update(['exchange_rate' => $rate]);
        $this->account->refresh();
    }
}
