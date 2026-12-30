<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\MembershipStatus;
use App\Enums\MeterType;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Building;
use App\Models\Lease;
use App\Models\User;
use App\Support\InvoiceMaker;
use App\Support\Meters;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class MorningMessageTest extends TestCase
{
    private Account $account;

    private User $owner;

    private Lease $lease;

    /** One room from 1 January 2027 at 50 USD, billed on day 1, 5 days to pay, no meters. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-01 03:00:00');
        config(['services.telegram' => ['token' => '1:TOKEN', 'username' => 'serei_test_bot', 'webhook_secret' => 'x']]);
        config(['inertia.ssr.enabled' => false]);
        Http::preventStrayRequests();
        [$this->account, $this->owner] = $this->business('Navy');
        DB::table('accounts')->update(['exchange_rate' => 4000]);
        $this->account->refresh();
        $this->lease = $this->lease($this->account, start: true);
        $this->owner->connectTelegram('100');
    }

    public function test_it_says_when_rooms_must_be_billed_but_not_every_day(): void
    {
        $this->works();
        $this->assertSame([1, 4, 8], $this->daysSent('2027-02', 20));
        Http::assertSent(fn ($request) => $request['chat_id'] === '100' && str_contains($request['text'], 'Rooms to bill:') && str_contains($request['text'], '• House A: 1'));
        $this->bill();
        // The next month is still running, and the invoice is not late yet.
        $this->assertSame(0, $this->morning('2027-02-21'));
    }

    public function test_a_month_nobody_billed_does_not_hide_the_next_one(): void
    {
        $this->works();
        $this->assertSame([1, 4, 8], $this->daysSent('2027-03', 20));
    }

    public function test_the_last_days_of_a_lease_must_be_billed_too(): void
    {
        $this->works();
        $this->travelTo('2027-02-01 03:00:00');
        $this->bill();
        DB::table('leases')->update(['status' => 'ended', 'ended_on' => '2027-02-14']);
        DB::table('invoices')->update(['due_on' => '2027-12-01']);
        $this->assertSame([15, 18, 22], $this->daysSent('2027-02', 28));
    }

    public function test_it_names_late_renters_and_what_is_left(): void
    {
        $this->works();
        $this->travelTo('2027-02-01 03:00:00');
        $this->bill(); // due on 6 February
        $this->actingAs($this->owner)->post('/invoices/'.DB::table('invoices')->value('ulid').'/payments', ['method' => 'cash', 'currency' => 'USD', 'amount' => '20', 'paid_on' => '2027-02-01'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([7, 10, 14], $this->daysSent('2027-02', 28));
        Http::assertSent(fn ($request) => str_contains($request['text'], 'Renter 101') && str_contains($request['text'], '$30') && ! str_contains($request['text'], 'Rooms to bill'));

        DB::table('payments')->update(['value' => 50 * 100 * 4000]);
        $this->assertSame(0, $this->morning('2027-02-14', again: true), 'a paid invoice is not late');
    }

    public function test_it_asks_for_meters_on_the_first_and_last_day_to_read_them(): void
    {
        $this->works();
        $this->meters();
        $this->assertSame([25, 31], $this->daysSent('2027-01', 31));
        Http::assertSent(fn ($request) => str_contains($request['text'], '• House A: 1 (by 31/01/2027)'));
    }

    public function test_it_does_not_ask_again_for_a_meter_that_was_read(): void
    {
        $this->works();
        $this->meters();
        $this->assertSame(1, $this->morning('2027-01-25'));
        $this->within($this->account, fn () => Meters::add($this->lease->fresh(), MeterType::Electricity, 150, '2027-01-26', 'value'));
        $this->assertSame(0, $this->morning('2027-01-31'));
    }

    public function test_it_is_never_sent_twice_on_one_day(): void
    {
        $this->works();
        $this->assertSame(1, $this->morning('2027-02-01'));
        $this->assertSame(0, $this->morning('2027-02-01'));
        $this->assertSame(1, $this->morning('2027-02-04'));
    }

    public function test_only_active_owners_and_managers_get_it(): void
    {
        $this->works();
        $this->member($this->account, Role::Manager)->connectTelegram('200');
        $this->member($this->account, Role::Caretaker)->connectTelegram('300');
        $this->member($this->account, Role::Manager, MembershipStatus::Inactive)->connectTelegram('400');
        $this->member($this->account, Role::Manager, MembershipStatus::Invited)->connectTelegram('500');
        $this->member($this->account, Role::Manager); // no Telegram

        $this->assertSame(2, $this->morning('2027-02-01'));
        $this->assertSame(['100', '200'], Http::recorded()->map(fn ($pair) => $pair[0]['chat_id'])->all());
    }

    public function test_each_business_hears_only_about_its_own_rooms(): void
    {
        $this->works();
        [$other, $owner] = $this->business('Other');
        $owner->connectTelegram('900');
        $this->assertSame(1, $this->morning('2027-02-01'), 'the other business has nothing to do');

        DB::table('accounts')->update(['exchange_rate' => 4000]);
        $this->lease($other, ['starts_on' => '2027-02-01'], start: true, house: 'Other House');
        $this->assertSame(1, $this->morning('2027-03-01', chat: '900'));
        Http::assertNotSent(fn ($request) => $request['chat_id'] === '900' && (str_contains($request['text'], 'House A') || str_contains($request['text'], 'Navy')));
        Http::assertNotSent(fn ($request) => $request['chat_id'] === '100' && str_contains($request['text'], 'Other House'));
    }

    public function test_nothing_is_sent_to_a_suspended_business_or_without_a_bot(): void
    {
        Http::fake();
        DB::table('accounts')->update(['status' => 'suspended']);
        $this->artisan('landlords:morning')->assertSuccessful();
        $this->assertSame(0, $this->morning('2027-02-01'));
        DB::table('accounts')->update(['status' => 'active']);
        config(['services.telegram.token' => null]);
        $this->assertSame(0, $this->morning('2027-02-01'));
        Http::assertNothingSent();
    }

    public function test_one_refused_message_does_not_stop_the_others_and_is_not_tried_again(): void
    {
        $this->member($this->account, Role::Manager)->connectTelegram('200');
        Http::fake(fn ($request) => $request['chat_id'] === '100'
            ? Http::response(['ok' => false, 'description' => 'Forbidden: bot was blocked by the user'], 403)
            : Http::response(['ok' => true, 'result' => []]));
        $this->travelTo('2027-02-01 01:00:00');
        $this->artisan('landlords:morning')->expectsOutput('Messages sent: 1')->assertSuccessful();
        Http::assertSentCount(2);
        $this->artisan('landlords:morning')->expectsOutput('Messages sent: 0')->assertSuccessful();
        Http::assertSentCount(2);
    }

    public function test_it_uses_the_language_of_the_person(): void
    {
        $this->works();
        $this->owner->update(['language' => 'km']);
        $this->morning('2027-02-01');
        Http::assertSent(fn ($request) => str_contains($request['text'], __('messages.morning_bill', [], 'km')) && ! str_contains($request['text'], 'messages.'));
    }

    public function test_a_long_list_is_cut(): void
    {
        $this->works();
        for ($i = 1; $i <= 12; $i++) {
            $this->building($this->account, "Block {$i}");
            $this->lease($this->account, number: "B{$i}", start: true, house: "Block {$i}");
        }
        $this->morning('2027-02-01');
        Http::assertSent(fn ($request) => str_contains($request['text'], 'And 3 more') && substr_count($request['text'], '•') === 10);
    }

    public function test_each_person_can_turn_it_off_and_on(): void
    {
        $this->works();
        $this->actingAs($this->owner)->get('/profile')->assertInertia(fn (Page $page) => $page->where('morning', ['on' => true, 'connected' => true]));
        $this->put('/profile/morning', ['on' => 'maybe'])->assertSessionHasErrors('on');
        $this->put('/profile/morning', ['on' => false])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, $this->morning('2027-02-01'));
        $this->put('/profile/morning', ['on' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $this->morning('2027-02-01'));

        $this->actingAs($this->member($this->account, Role::Caretaker))->get('/profile')->assertInertia(fn (Page $page) => $page->where('morning', null));
    }

    public function test_it_runs_at_eight_in_phnom_penh(): void
    {
        $event = collect(app(Schedule::class)->events())->sole(fn ($event) => str_contains($event->command, 'landlords:morning'));
        $this->travelTo('2027-02-05 01:00:00');
        $this->assertTrue($event->isDue($this->app));
        $this->travelTo('2027-02-05 08:00:00');
        $this->assertFalse($event->isDue($this->app));
    }

    /** Run the command on a date, and return how many messages Telegram got. */
    private function morning(string $date, ?string $chat = null, bool $again = false): int
    {
        $this->travelTo($date.' 01:00:00');
        if ($again) {
            DB::table('account_users')->update(['morning_sent_on' => null]);
        }
        $count = fn () => Http::recorded(fn ($request) => $chat === null || $request['chat_id'] === $chat)->count();
        $before = $count();
        $this->artisan('landlords:morning')->assertSuccessful();

        return $count() - $before;
    }

    private function daysSent(string $month, int $last): array
    {
        return array_values(array_filter(range(1, $last), fn (int $day) => $this->morning(sprintf('%s-%02d', $month, $day)) > 0));
    }

    private function bill(): void
    {
        $this->within($this->account, fn () => app(InvoiceMaker::class)->makeAll($this->lease->fresh()));
    }

    /** An electricity price, and the number on the first day. */
    private function meters(): void
    {
        $this->within($this->account, function () {
            Building::sole()->changePrice(MeterType::Electricity, 1000, Currency::KHR, '2027-01-01');
            Meters::add($this->lease->fresh(), MeterType::Electricity, 100, '2027-01-01', 'value');
        });
    }

    private function works(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);
    }
}
