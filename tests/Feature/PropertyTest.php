<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Building;
use App\Models\Plan;
use App\Models\Room;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class PropertyTest extends TestCase
{
    public function test_an_owner_adds_changes_and_deletes_a_building(): void
    {
        [$account, $owner] = $this->business();
        $form = ['name' => 'House A', 'address' => 'Street 1', 'billing_day' => 25, 'due_days' => 7, 'electricity_billed' => false, 'water_billed' => false];

        $this->actingAs($owner)->get('/buildings/create')->assertOk();
        $this->post('/buildings', $form)->assertSessionHasNoErrors();
        $building = $this->within($account, fn () => Building::firstOrFail());

        $this->get("/buildings/{$building->ulid}/edit")->assertOk();
        $this->put("/buildings/{$building->ulid}", [...$form, 'name' => 'House B'])->assertRedirect("/buildings/{$building->ulid}");
        $this->assertDatabaseHas('buildings', ['name' => 'House B', 'billing_day' => 25]);

        $this->delete("/buildings/{$building->ulid}")->assertRedirect('/');
        $this->assertDatabaseCount('buildings', 0);
    }

    public function test_billing_day_must_exist_in_every_month(): void
    {
        [, $owner] = $this->business();

        $this->actingAs($owner)->post('/buildings', ['name' => 'A', 'billing_day' => 31, 'due_days' => 5])->assertSessionHasErrors('billing_day');
    }

    public function test_a_building_with_rooms_cannot_be_deleted(): void
    {
        [$account, $owner] = $this->business();
        $building = $this->building($account);
        $this->room($building);

        $this->actingAs($owner)->delete("/buildings/{$building->ulid}")->assertSessionHasErrors('delete');
        $this->assertDatabaseCount('buildings', 1);
    }

    public function test_rooms_are_added_in_one_step(): void
    {
        [$account, $owner] = $this->business();
        $url = "/buildings/{$this->building($account)->ulid}/rooms";

        $this->actingAs($owner)->post($url, $this->roomForm(['to' => '105', 'rent' => '50.50']))->assertSessionHasNoErrors();
        $this->post($url, $this->roomForm(['from' => 'a08', 'to' => 'A10', 'rent' => '200,000', 'currency' => 'KHR']))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('rooms', 8);
        $this->assertDatabaseHas('rooms', ['number' => '105', 'default_rent' => 5050, 'currency' => 'USD']);
        $this->assertDatabaseHas('rooms', ['number' => 'A09', 'default_rent' => 200000, 'currency' => 'KHR']);
    }

    public function test_bad_ranges_and_rents_are_refused(): void
    {
        [$account, $owner] = $this->business();
        $url = "/buildings/{$this->building($account)->ulid}/rooms";
        $this->actingAs($owner);

        $this->post($url, $this->roomForm(['from' => '110', 'to' => '101']))->assertSessionHasErrors('to');
        $this->post($url, $this->roomForm(['from' => 'A1', 'to' => 'B5']))->assertSessionHasErrors('to');
        $this->post($url, $this->roomForm(['from' => '1', 'to' => '999999']))->assertSessionHasErrors('to');
        $this->post($url, $this->roomForm(['rent' => '-5']))->assertSessionHasErrors('rent');
        $this->post($url, $this->roomForm(['rent' => '100.5', 'currency' => 'KHR']))->assertSessionHasErrors('rent');
        $this->post($url, $this->roomForm(['currency' => 'EUR']))->assertSessionHasErrors('currency');
        $this->post($url, $this->roomForm(['from' => ['x'], 'rent' => ['x'], 'currency' => ['x']]))->assertSessionHasErrors(['from', 'rent', 'currency']);
        $this->assertDatabaseCount('rooms', 0);
    }

    public function test_adding_a_range_with_an_existing_room_adds_nothing(): void
    {
        [$account, $owner] = $this->business();
        $building = $this->building($account);
        $this->room($building, '103');

        $this->actingAs($owner)->post("/buildings/{$building->ulid}/rooms", $this->roomForm(['to' => '105']))->assertSessionHasErrors('from');
        $this->assertDatabaseCount('rooms', 1);
    }

    public function test_the_plan_limit_covers_all_buildings(): void
    {
        [$account, $owner] = $this->business();
        $this->afterFreeMonths($account);
        $first = $this->building($account, 'A');
        $second = $this->building($account, 'B');

        $this->actingAs($owner)->post("/buildings/{$first->ulid}/rooms", $this->roomForm(['to' => '108']))->assertSessionHasNoErrors();
        $this->post("/buildings/{$second->ulid}/rooms", $this->roomForm(['to' => '103']))->assertSessionHasErrors('from');
        $this->assertDatabaseCount('rooms', 8);
        $this->post("/buildings/{$second->ulid}/rooms", $this->roomForm(['to' => '102']))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('rooms', 10);
    }

    public function test_the_plan_is_mentioned_only_when_it_is_full(): void
    {
        [$account, $owner] = $this->business();
        $this->afterFreeMonths($account);
        $building = $this->building($account);
        $caretaker = $this->member($account, Role::Caretaker);
        $this->within($account, fn () => $building->caretakers()->attach($caretaker->id, ['account_id' => $account->id]));
        $full = fn (?int $limit) => $this->get('/')->assertInertia(fn (Page $page) => $page->where('full_plan', $limit)->missing('usage'));

        $this->actingAs($owner)->post("/buildings/{$building->ulid}/rooms", $this->roomForm(['to' => '109']))->assertSessionHasNoErrors();
        $full(null);
        $this->post("/buildings/{$building->ulid}/rooms", $this->roomForm(['from' => '110']))->assertSessionHasNoErrors();
        $full(10);
        $this->actingAs($this->member($account, Role::Manager));
        $full(10);
        $this->actingAs($caretaker);
        $full(null);
    }

    public function test_retired_rooms_free_a_place_but_cannot_come_back_past_the_limit(): void
    {
        [$account, $owner] = $this->business();
        $this->afterFreeMonths($account);
        $building = $this->building($account);
        $retired = $this->room($building, '1', 'retired');
        $form = ['number' => '1', 'floor' => 1, 'rent' => '50', 'currency' => 'USD', 'status' => 'active'];

        $this->actingAs($owner)->post("/buildings/{$building->ulid}/rooms", $this->roomForm(['to' => '110']))->assertSessionHasNoErrors();
        $this->put("/rooms/{$retired->ulid}", $form)->assertSessionHasErrors('status');
        $this->put("/rooms/{$retired->ulid}", [...$form, 'status' => 'retired', 'rent' => '60'])->assertSessionHasNoErrors();
    }

    public function test_a_room_can_be_changed_but_not_to_a_used_number(): void
    {
        [$account, $owner] = $this->business();
        $building = $this->building($account);
        $room = $this->room($building, '101');
        $this->room($building, '102');
        $form = ['number' => '101', 'floor' => 2, 'rent' => '65', 'currency' => 'USD', 'status' => 'repair'];

        $this->actingAs($owner)->get("/rooms/{$room->ulid}/edit")->assertInertia(fn (Page $page) => $page->where('room.rent', '50.00'));
        $this->put("/rooms/{$room->ulid}", [...$form, 'number' => '102'])->assertSessionHasErrors('number');
        $this->put("/rooms/{$room->ulid}", $form)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('rooms', ['number' => '101', 'floor' => 2, 'default_rent' => 6500, 'status' => 'repair']);
    }

    public function test_rooms_are_listed_in_natural_order(): void
    {
        [$account, $owner] = $this->business();
        $building = $this->building($account);
        foreach (['10', '2', '1'] as $number) {
            $this->room($building, $number);
        }

        $this->actingAs($owner)->get("/buildings/{$building->ulid}")->assertInertia(fn (Page $page) => $page
            ->where('rooms.0.number', '1')->where('rooms.1.number', '2')->where('rooms.2.number', '10'));
    }

    public function test_changes_are_logged_with_who_and_what(): void
    {
        [$account, $owner] = $this->business();
        $room = $this->room($this->building($account));

        $this->actingAs($owner)->put("/rooms/{$room->ulid}", ['number' => '101', 'floor' => 1, 'rent' => '65', 'currency' => 'USD', 'status' => 'active']);

        $log = $this->within($account, fn () => AuditLog::latest('id')->first());
        $this->assertSame('room.updated', $log->action);
        $this->assertSame($owner->id, $log->user_id);
        $this->assertSame(['rent' => '50.00 USD'], $log->before);
        $this->assertSame(['rent' => '65.00 USD'], $log->after);
    }

    public function test_caretakers_see_only_their_buildings_and_change_nothing(): void
    {
        [$account] = $this->business();
        $mine = $this->building($account, 'Mine');
        $hidden = $this->building($account, 'Hidden');
        $room = $this->room($mine);
        $caretaker = $this->member($account, Role::Caretaker);
        $this->within($account, fn () => $mine->caretakers()->attach($caretaker->id, ['account_id' => $account->id]));

        $this->actingAs($caretaker)->get('/')->assertInertia(fn (Page $page) => $page
            ->has('buildings', 1)->where('buildings.0.name', 'Mine')->where('full_plan', null));
        $this->get("/buildings/{$mine->ulid}")->assertOk();
        $this->get("/buildings/{$hidden->ulid}")->assertNotFound();
        $this->post('/buildings', ['name' => 'X', 'billing_day' => 1, 'due_days' => 1])->assertForbidden();
        $this->get("/rooms/{$room->ulid}/edit")->assertForbidden();
        $this->post("/buildings/{$mine->ulid}/rooms", $this->roomForm())->assertForbidden();
        $this->assertSame(1, $this->within($account, fn () => Room::count()));
    }

    public function test_a_new_business_has_no_room_limit_for_three_months(): void
    {
        $this->travelTo('2027-01-10 18:00'); // 11 January in Phnom Penh
        [$account, $owner] = $this->business();
        $building = $this->building($account);
        $home = fn () => $this->get('/')->assertOk();
        $this->actingAs($owner)->post("/buildings/{$building->ulid}/rooms", $this->roomForm(['to' => '130']))->assertRedirect()->assertSessionHasNoErrors();
        $home()->assertInertia(fn (Page $page) => $page->where('free_months', ['until' => '2027-04-11', 'limit' => 10])->where('full_plan', null));

        $this->travelTo('2027-04-11 16:59'); // still 11 April in Phnom Penh
        $this->post("/buildings/{$building->ulid}/rooms", $this->roomForm(['from' => '131', 'to' => '131']))->assertRedirect()->assertSessionHasNoErrors();

        $this->travelTo('2027-04-11 17:00'); // 12 April in Phnom Penh
        $home()->assertInertia(fn (Page $page) => $page->where('free_months', null)->where('full_plan', 10)->where('buildings.0.active', 31));
        $this->post("/buildings/{$building->ulid}/rooms", $this->roomForm(['from' => '132', 'to' => '132']))->assertSessionHasErrors();
        $this->get("/buildings/{$building->ulid}")->assertOk();
    }

    public function test_a_bigger_plan_is_not_called_free(): void
    {
        [$account, $owner] = $this->business();
        $account->plan()->associate(Plan::where('code', 'standard')->sole())->saveQuietly();

        $this->actingAs($owner)->get('/')->assertInertia(fn (Page $page) => $page->where('free_months', null));
    }

    public function test_a_caretaker_does_not_see_the_free_months(): void
    {
        [$account] = $this->business();

        $this->actingAs($this->member($account, Role::Caretaker))->get('/')->assertInertia(fn (Page $page) => $page->where('free_months', null));
    }

    private function afterFreeMonths(Account $account): void
    {
        $account->forceFill(['free_until' => null])->saveQuietly();
    }
}
