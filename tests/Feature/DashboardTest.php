<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\User;
use App\Support\InvoiceMaker;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    private Account $account;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 03:00:00');
        [$this->account, $this->owner] = $this->business();
        $this->actingAs($this->owner);
    }

    public function test_a_new_business_sees_the_first_steps(): void
    {
        $this->home()->assertInertia(fn (Page $page) => $page
            ->where('dashboard.setup', ['building' => null, 'rooms' => false, 'rate' => false, 'prices' => false, 'lease' => false])
            ->where('dashboard.rent', ['usd' => 0, 'khr' => 0])->has('dashboard.received', 6)->has('dashboard.payments', 0));

        $building = $this->building($this->account);
        $this->room($building);
        $this->home()->assertInertia(fn (Page $page) => $page->where('dashboard.setup.building', $building->ulid)->where('dashboard.setup.rooms', true));

        $this->rate();
        $this->lease($this->account, number: '102', start: true);
        $this->home()->assertInertia(fn (Page $page) => $page->where('dashboard.setup', null));
    }

    public function test_received_money_is_added_up_by_month_without_voided_payments(): void
    {
        $this->rate();
        $invoice = $this->invoice($this->lease($this->account, start: true));
        $this->pay($invoice, ['amount' => '10', 'paid_on' => '2027-01-31']);
        $this->pay($invoice, ['amount' => '20', 'paid_on' => '2027-02-01']);
        $this->pay($invoice, ['amount' => '40000', 'currency' => 'KHR', 'paid_on' => '2027-02-01']);

        $this->home()->assertInertia(fn (Page $page) => $page
            ->where('dashboard.received.0.month', '2026-09')
            ->where('dashboard.received.4', ['month' => '2027-01', 'usd' => 1000, 'khr' => 40000, 'count' => 1])
            ->where('dashboard.received.5', ['month' => '2027-02', 'usd' => 3000, 'khr' => 120000, 'count' => 2])
            ->has('dashboard.payments', 3)->where('dashboard.payments.0.currency', 'KHR')->where('dashboard.payments.0.invoice', $invoice->ulid));

        $payment = $this->within($this->account, fn () => $invoice->payments()->latest('id')->first());
        $this->post("/payments/{$payment->ulid}/void", ['reason' => 'Wrong'])->assertRedirect()->assertSessionHasNoErrors();
        $this->home()->assertInertia(fn (Page $page) => $page->where('dashboard.received.5.usd', 2000)->has('dashboard.payments', 2));
    }

    public function test_the_month_follows_phnom_penh_time(): void
    {
        $this->travelTo('2027-02-28 18:00:00'); // already 1 March there
        $this->home()->assertInertia(fn (Page $page) => $page->where('dashboard.received.0.month', '2026-10')->where('dashboard.received.5.month', '2027-03'));
    }

    public function test_rent_counts_running_leases_with_the_rent_of_today(): void
    {
        $lease = $this->lease($this->account, start: true);
        $this->lease($this->account, ['rent' => 200000, 'currency' => 'KHR'], '102', start: true);
        $this->lease($this->account, number: '103'); // a draft
        $this->within($this->account, function () use ($lease) {
            $lease->rents()->create(['amount' => 6000, 'starts_on' => '2027-02-01']);
            $lease->rents()->create(['amount' => 9000, 'starts_on' => '2027-03-01']);
        });

        $this->home()->assertInertia(fn (Page $page) => $page->where('dashboard.rent', ['usd' => 6000, 'khr' => 200000]));
    }

    public function test_finished_months_wait_for_an_invoice(): void
    {
        $this->rate();
        $lease = $this->lease($this->account, start: true);
        $this->lease($this->account, ['starts_on' => '2027-02-01'], '102', start: true); // this month is not over
        $this->home()->assertInertia(fn (Page $page) => $page->has('dashboard.to_bill', 1)
            ->where('dashboard.to_bill.0.name', 'House A')->where('dashboard.to_bill.0.count', 1));

        $this->invoice($lease);
        $this->home()->assertInertia(fn (Page $page) => $page->has('dashboard.to_bill', 0));
    }

    public function test_leases_that_end_soon_are_listed_nearest_first(): void
    {
        foreach (['101' => '2027-03-03', '102' => '2027-03-04', '103' => '2027-01-31', '104' => null] as $number => $ends) {
            $this->lease($this->account, ['ends_on' => $ends], (string) $number, start: true);
        }

        $this->home()->assertInertia(fn (Page $page) => $page->where('dashboard.ending.count', 2)
            ->where('dashboard.ending.leases.0.ends_on', '2027-01-31')->where('dashboard.ending.leases.0.past', true)
            ->where('dashboard.ending.leases.1.ends_on', '2027-03-03')->where('dashboard.ending.leases.1.past', false));
    }

    public function test_deposits_still_held_after_a_lease_ended_are_listed_oldest_first(): void
    {
        $lease = fn (string $number, string $ended) => tap($this->lease($this->account, number: $number, start: true), fn (Lease $lease) => DB::table('leases')
            ->where('id', $lease->id)->update(['status' => 'ended', 'ended_on' => $ended]));
        $new = $lease('101', '2027-01-20');
        $old = $lease('102', '2027-01-10');
        $running = $this->lease($this->account, number: '103', start: true);
        $settled = $lease('104', '2027-01-05');
        $entry = fn (Lease $lease, string $type, int $amount, string $currency = 'USD') => $this->within($this->account, fn () => $lease->deposits()
            ->create(['type' => $type, 'amount' => $amount, 'currency' => $currency, 'happened_on' => '2027-01-01', 'note' => 'x']));

        $entry($new, 'received', 5000);
        $entry($new, 'deducted', 1500);
        $entry($new, 'received', 40000, 'KHR');
        $entry($old, 'received', 6000);
        $entry($running, 'received', 5000);
        $entry($settled, 'received', 5000);
        $refund = $entry($settled, 'refunded', 5000);
        [$other] = $this->business('Other');
        $foreign = $this->lease($other, start: true);
        $this->within($other, fn () => $foreign->deposits()->create(['type' => 'received', 'amount' => 1, 'currency' => 'USD', 'happened_on' => '2027-01-01']));
        DB::table('leases')->where('id', $foreign->id)->update(['status' => 'ended', 'ended_on' => '2027-01-01']);

        $this->home()->assertInertia(fn (Page $page) => $page->where('dashboard.deposits.count', 2)->has('dashboard.deposits.leases', 2)
            ->where('dashboard.deposits.leases.0.id', $old->ulid)->where('dashboard.deposits.leases.0.ended_on', '2027-01-10')
            ->where('dashboard.deposits.leases.1.held', [['amount' => 3500, 'currency' => 'USD'], ['amount' => 40000, 'currency' => 'KHR']]));

        // A refund entered by mistake: the money is held again.
        $this->post("/deposits/{$refund->ulid}/void", ['reason' => 'Not paid yet'])->assertRedirect()->assertSessionHasNoErrors();
        $this->home()->assertInertia(fn (Page $page) => $page->where('dashboard.deposits.count', 3)->where('dashboard.deposits.leases.0.id', $settled->ulid));

        // Giving the money back takes it off the list.
        $this->post("/leases/{$old->ulid}/deposits", ['type' => 'refunded', 'amount' => '60', 'currency' => 'USD', 'happened_on' => '2027-02-01'])->assertRedirect()->assertSessionHasNoErrors();
        $this->home()->assertInertia(fn (Page $page) => $page->where('dashboard.deposits.count', 2));
    }

    public function test_caretakers_get_no_dashboard_and_managers_do(): void
    {
        $building = $this->building($this->account);
        $caretaker = $this->member($this->account, Role::Caretaker);
        $this->within($this->account, fn () => $building->caretakers()->attach($caretaker->id, ['account_id' => $this->account->id]));

        $this->actingAs($caretaker)->get('/')->assertOk()->assertInertia(fn (Page $page) => $page->has('buildings', 1)->where('dashboard', null)->where('owed', null));
        $this->actingAs($this->member($this->account, Role::Manager))->get('/')->assertInertia(fn (Page $page) => $page->has('dashboard.rent'));
    }

    public function test_more_leases_do_not_need_more_queries(): void
    {
        $this->rate();
        $this->lease($this->account, ['ends_on' => '2027-02-10'], start: true);
        $few = $this->queries();
        foreach (range(102, 108) as $number) {
            $this->lease($this->account, ['ends_on' => '2027-02-10'], (string) $number, start: true);
        }

        $this->assertSame($few, $this->queries());
    }

    private function queries(): int
    {
        $this->home(); // the first visit also writes the session
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->home();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    private function home()
    {
        return $this->get('/')->assertOk();
    }

    private function rate(): void
    {
        DB::table('accounts')->update(['exchange_rate' => 4000]);
        $this->account->refresh();
    }

    private function invoice(Lease $lease): Invoice
    {
        return $this->within($this->account, function () use ($lease) {
            app(InvoiceMaker::class)->makeAll($lease);

            return $lease->invoices()->sole();
        });
    }

    private function pay(Invoice $invoice, array $data): void
    {
        $this->post("/invoices/{$invoice->ulid}/payments", ['method' => 'cash', 'currency' => 'USD', ...$data])->assertRedirect()->assertSessionHasNoErrors();
    }
}
