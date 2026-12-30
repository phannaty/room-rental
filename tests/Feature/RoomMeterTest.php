<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\MeterType;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Building;
use App\Models\Lease;
use App\Models\RoomMeter;
use App\Models\User;
use App\Support\InvoiceMaker;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;
use LogicException;
use Tests\TestCase;

class RoomMeterTest extends TestCase
{
    private Account $account;

    private User $owner;

    private Building $building;

    private string $url;

    /** @var array<string, Lease> */
    private array $leases = [];

    /** Rooms 101 and 102 start on 1 January 2027 at 100 kWh and 10 m³. Electricity is 1000 riel, water 2000 riel. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-01 03:00:00');
        [$this->account, $this->owner] = $this->business();
        DB::table('accounts')->update(['exchange_rate' => 4000]);
        $this->leases = ['101' => $this->lease($this->account), '102' => $this->lease($this->account, number: '102')];
        $this->building = $this->within($this->account, function () {
            array_walk($this->leases, fn (Lease $lease) => $lease->load('room'));
            $building = Building::sole();
            $building->changePrice(MeterType::Electricity, 1000, Currency::KHR);
            $building->changePrice(MeterType::Water, 2000, Currency::KHR);

            return $building;
        });
        $this->url = "/buildings/{$this->building->ulid}";
        $this->actingAs($this->owner);
    }

    public function test_a_mixed_building_bills_each_room_for_its_own_meters(): void
    {
        $this->direct('102', 'electricity', true, '2027-01-01');
        $this->start('101');
        $this->post("/leases/{$this->leases['102']->ulid}/start", ['bills_from' => '2027-01-01', 'vehicles' => 0, 'electricity' => ''])
            ->assertSessionHasErrors('water')->assertSessionDoesntHaveErrors('electricity');
        $this->start('102', ['electricity' => '']);
        $this->get("/leases/{$this->leases['102']->ulid}")->assertInertia(fn (Page $page) => $page->where('meters', ['water']));
        $this->get("/rooms/{$this->leases['102']->room->ulid}")->assertInertia(fn (Page $page) => $page->where('room.direct', ['electricity']));
        $this->get("/rooms/{$this->leases['101']->room->ulid}")->assertInertia(fn (Page $page) => $page->where('room.direct', []));
        $this->get("$this->url/readings")->assertInertia(fn (Page $page) => $page
            ->where('rooms.0.types', ['electricity', 'water'])->where('rooms.1.types', ['water'])->where('direct', []));

        $this->travelTo('2027-02-01 03:00:00');
        $this->read('101', '150', '15');
        $this->read('102', '', '12');
        $this->bill();
        $this->assertSame(['electricity' => 50, 'water' => 5], $this->units('101'));
        $this->assertSame(['water' => 2], $this->units('102'));
    }

    public function test_a_room_that_pays_both_directly_never_waits_for_a_reading(): void
    {
        $this->direct('102', 'electricity', true, '2027-01-01');
        $this->direct('102', 'water', true, '2027-01-01');
        $this->start('102', ['electricity' => '', 'water' => '']);
        $this->get("$this->url/readings")->assertInertia(fn (Page $page) => $page->has('rooms', 0)->where('direct', ['102']));

        $this->travelTo('2027-02-01 03:00:00');
        $this->get("$this->url/invoices")->assertInertia(fn (Page $page) => $page->where('waiting.0.problem', null));
        $this->bill();
        $this->assertSame([], $this->units('102'));

        // Moving out asks for no number either.
        $this->post("/leases/{$this->leases['102']->ulid}/end", ['ended_on' => '2027-02-01'])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_a_month_uses_the_choice_of_its_last_day(): void
    {
        $this->start('101');
        $this->start('102');
        $this->direct('101', 'electricity', true, '2027-01-31');
        $this->direct('102', 'electricity', true, '2027-02-01');
        $this->travelTo('2027-02-01 03:00:00');
        // January is still charged for 102, so its last number is needed.
        $this->read('101', '', '15');
        $this->read('102', '', '15');
        $this->get("$this->url/invoices")->assertInertia(fn (Page $page) => $page->where('waiting.0.problem', null)->where('waiting.1.problem', 'needs_reading'));
        $this->read('102', '130', '');
        $this->bill();
        $this->assertSame(['water' => 5], $this->units('101'));
        $this->assertSame(['electricity' => 30, 'water' => 5], $this->units('102'));
    }

    public function test_a_late_invoice_keeps_the_choice_of_its_own_month(): void
    {
        $this->start('101');
        $this->direct('101', 'electricity', true, '2027-02-01');
        $this->travelTo('2027-03-01 03:00:00');
        $this->read('101', '140', '15', '2027-01-31');
        $this->read('101', '', '18', '2027-02-28');
        $this->bill();
        $this->assertSame([40], $this->all('electricity'));
        $this->assertSame([5, 3], $this->all('water'));
    }

    public function test_units_used_while_paying_edc_are_not_charged_later(): void
    {
        $this->start('101');
        $this->direct('101', 'electricity', true, '2027-02-01');
        $this->travelTo('2027-02-01 03:00:00');
        $this->read('101', '150', '15', '2027-01-31');
        $this->bill();
        $this->travelTo('2027-03-01 03:00:00');
        $this->read('101', '', '15', '2027-02-28');
        $this->bill();

        $this->direct('101', 'electricity', false, '2027-03-01');
        $this->read('101', '400', '', '2027-03-01');
        $this->travelTo('2027-04-01 03:00:00');
        $this->read('101', '460', '15', '2027-03-31');
        $this->bill();
        $this->assertSame([50, 60], $this->all('electricity'));
    }

    public function test_a_room_that_paid_edc_from_the_first_day_can_start_to_pay_the_landlord(): void
    {
        $this->direct('101', 'electricity', true, '2027-01-01');
        $this->start('101', ['electricity' => '']);
        $this->travelTo('2027-02-01 03:00:00');
        $this->read('101', '', '15', '2027-01-31');
        $this->bill();
        $this->direct('101', 'electricity', false, '2027-02-01');
        $this->read('101', '700', '', '2027-02-01');
        $this->travelTo('2027-03-01 03:00:00');
        $this->read('101', '725', '15', '2027-02-28');
        $this->bill();
        $this->assertSame([25], $this->all('electricity'));
    }

    public function test_made_invoices_do_not_change_and_the_choice_stays_with_the_room(): void
    {
        $this->start('101');
        $this->travelTo('2027-02-01 03:00:00');
        $this->read('101', '150', '15');
        $this->bill();
        $before = DB::table('invoice_lines')->get()->toJson();
        $this->direct('101', 'electricity', true, '2027-01-01');
        $this->assertSame($before, DB::table('invoice_lines')->get()->toJson());

        $this->post("/leases/{$this->leases['101']->ulid}/end", ['ended_on' => '2027-02-01', 'water' => '15'])->assertRedirect()->assertSessionHasNoErrors();
        $this->within($this->account, fn () => $this->assertSame(['water'], $this->leases['101']->room->fresh()->meterTypes()));
    }

    public function test_the_building_answer_wins_when_nobody_pays_the_landlord(): void
    {
        $this->direct('102', 'electricity', true, '2027-01-01');
        $this->within($this->account, fn () => $this->building->changePrice(MeterType::Electricity, null, Currency::KHR, '2027-01-01'));
        $this->get("$this->url/direct-rooms")->assertInertia(fn (Page $page) => $page->where('types', ['water']));
        $this->get("/rooms/{$this->leases['102']->room->ulid}")->assertInertia(fn (Page $page) => $page->where('room.direct', []));
        $this->within($this->account, fn () => $this->assertSame(['water'], $this->leases['101']->room->fresh()->meterTypes()));
    }

    public function test_the_building_page_shows_the_prices(): void
    {
        $this->get($this->url)->assertInertia(fn (Page $page) => $page
            ->where('prices.electricity', ['amount' => 1000, 'currency' => 'KHR'])->where('prices.water.amount', 2000));
        $this->within($this->account, fn () => $this->building->changePrice(MeterType::Electricity, null, Currency::KHR, '2027-01-01'));
        $this->get($this->url)->assertInertia(fn (Page $page) => $page->missing('prices.electricity')->has('prices.water'));
    }

    public function test_the_page_shows_and_saves_only_changes_and_logs_them(): void
    {
        $this->direct('102', 'electricity', true, '2027-02-01');
        $this->direct('102', 'electricity', true, '2027-03-01'); // the same choice adds nothing
        $this->assertDatabaseCount('room_meters', 1);
        $this->get("$this->url/direct-rooms")->assertInertia(fn (Page $page) => $page->component('Buildings/DirectRooms')
            ->where('rooms.0.meters.electricity', ['direct' => false, 'later' => null])
            ->where('rooms.1.meters.electricity', ['direct' => true, 'later' => '2027-02-01'])
            ->where('rooms.1.meters.water.direct', false));
        $log = DB::table('audit_logs')->where('action', 'room_meter.created')->sole();
        $this->assertSame($this->owner->id, $log->user_id);
        $this->assertStringContainsString('102', $log->label);

        $this->put("$this->url/direct-rooms", ['starts_on' => 'soon', 'changes' => []])->assertSessionHasErrors(['starts_on', 'changes']);
        $this->put("$this->url/direct-rooms", ['starts_on' => '2027-01-01', 'changes' => [['room' => $this->leases['101']->room->ulid, 'type' => 'gas', 'direct' => true]]])->assertSessionHasErrors('changes.0.type');
    }

    public function test_many_rooms_and_both_meters_are_saved_in_one_step(): void
    {
        $changes = [];
        foreach ($this->leases as $lease) {
            foreach (['electricity', 'water'] as $type) {
                $changes[] = ['room' => $lease->room->ulid, 'type' => $type, 'direct' => true];
            }
        }
        $this->put("$this->url/direct-rooms", ['starts_on' => '2027-01-01', 'changes' => $changes])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('room_meters', 4);
    }

    public function test_a_room_of_another_building_is_refused_and_nothing_is_saved(): void
    {
        $other = $this->lease($this->account, number: '9', house: 'House B');
        $this->within($this->account, fn () => $other->load('room'));
        $this->put("$this->url/direct-rooms", ['starts_on' => '2027-01-01', 'changes' => [
            ['room' => $this->leases['101']->room->ulid, 'type' => 'water', 'direct' => true],
            ['room' => $other->room->ulid, 'type' => 'water', 'direct' => true],
        ]])->assertNotFound();
        $this->assertDatabaseCount('room_meters', 0);
    }

    public function test_managers_can_change_it_but_caretakers_cannot(): void
    {
        $caretaker = $this->member($this->account, Role::Caretaker);
        $this->within($this->account, fn () => $this->building->caretakers()->attach($caretaker->id, ['account_id' => $this->account->id]));
        $change = ['starts_on' => '2027-01-01', 'changes' => [['room' => $this->leases['101']->room->ulid, 'type' => 'water', 'direct' => true]]];
        $this->actingAs($caretaker)->get("$this->url/direct-rooms")->assertForbidden();
        $this->put("$this->url/direct-rooms", $change)->assertForbidden();
        $this->assertDatabaseCount('room_meters', 0);
        $this->get($this->url)->assertInertia(fn (Page $page) => $page->where('prices', null));

        $this->actingAs($this->member($this->account, Role::Manager))->put("$this->url/direct-rooms", $change)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('room_meters', 1);
    }

    public function test_the_morning_message_does_not_ask_to_read_a_meter_that_is_paid_directly(): void
    {
        $this->direct('102', 'electricity', true, '2027-01-01');
        $this->direct('102', 'water', true, '2027-01-01');
        $this->start('101');
        $this->start('102', ['electricity' => '', 'water' => '']);
        $this->within($this->account, function () {
            $maker = app(InvoiceMaker::class);
            $this->assertTrue($maker->needsReading($this->leases['101']->fresh(), '2027-01-01', '2027-01-31'));
            $this->assertFalse($maker->needsReading($this->leases['102']->fresh(), '2027-01-01', '2027-01-31'));
        });
    }

    public function test_the_read_meters_page_stays_fast(): void
    {
        $queries = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get("$this->url/readings")->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->start('101');
        $few = $queries();
        foreach (range(103, 110) as $number) {
            $this->lease($this->account, number: (string) $number, start: true);
        }
        $this->assertSame($few, $queries());
    }

    public function test_rows_cannot_be_changed_and_the_database_refuses_another_landlords_room(): void
    {
        $this->direct('101', 'water', true, '2027-01-01');
        $row = $this->within($this->account, fn () => RoomMeter::sole());
        foreach ([fn () => $row->update(['is_billed' => true]), fn () => $row->delete()] as $change) {
            try {
                $this->within($this->account, $change);
                $this->fail('A room meter was changed.');
            } catch (LogicException) {
                $this->assertDatabaseHas('room_meters', ['id' => $row->id, 'is_billed' => false]);
            }
        }

        [$other] = $this->business('Other');
        $theirs = $this->room($this->building($other));
        $this->expectException(QueryException::class);
        DB::table('room_meters')->where('id', $row->id)->update(['room_id' => $theirs->id]);
    }

    private function direct(string $room, string $type, bool $direct, string $from): TestResponse
    {
        return $this->put("$this->url/direct-rooms", ['starts_on' => $from, 'changes' => [['room' => $this->leases[$room]->room->ulid, 'type' => $type, 'direct' => $direct]]])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    private function start(string $room, array $changes = []): void
    {
        $this->post("/leases/{$this->leases[$room]->ulid}/start", [...['bills_from' => '2027-01-01', 'electricity' => '100', 'water' => '10', 'vehicles' => 0], ...$changes])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    private function read(string $room, string $electricity, string $water, ?string $date = null): void
    {
        $this->post("$this->url/readings", [
            'read_on' => $date ?? now('Asia/Phnom_Penh')->toDateString(),
            'readings' => [['lease' => $this->leases[$room]->ulid, 'electricity' => $electricity, 'water' => $water]],
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function bill(): void
    {
        $this->post("$this->url/invoices")->assertRedirect()->assertSessionHasNoErrors();
    }

    /** Units on the invoices of one room, for example ['water' => 5]. */
    private function units(string $room): array
    {
        return DB::table('invoice_lines')->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->where('invoices.lease_id', $this->leases[$room]->id)->whereIn('type', ['electricity', 'water'])
            ->orderBy('invoice_lines.id')->pluck('quantity', 'type')->all();
    }

    /** Units on every invoice, oldest first. */
    private function all(string $type): array
    {
        return DB::table('invoice_lines')->where('type', $type)->orderBy('id')->pluck('quantity')->all();
    }
}
