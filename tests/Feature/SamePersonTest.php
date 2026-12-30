<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Lease;
use App\Models\Renter;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** Adding a renter whose phone number is already in the list. */
class SamePersonTest extends TestCase
{
    private Account $account;

    private User $owner;

    private Lease $lease;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-05 03:00:00');
        [$this->account, $this->owner] = $this->business();
        $this->lease = $this->lease($this->account, start: true);
        DB::table('renters')->update(['phone' => '+85512345678']);
        $this->actingAs($this->owner);
    }

    public function test_the_renter_form_asks_and_shows_who_it_is(): void
    {
        $form = ['name' => 'Dara', 'phone' => '012 345 678'];
        $this->from('/renters/create')->post('/renters', $form)->assertRedirect('/renters/create')->assertSessionHasErrors('different_person');
        $this->get('/renters/create')->assertInertia(fn (Page $page) => $page->has('same_renters', 1)
            ->where('same_renters.0', ['id' => $this->renter()->ulid, 'name' => 'Renter 101', 'rooms' => [$this->within($this->account, fn () => $this->lease->room->title())]]));
        $this->get('/renters/create')->assertInertia(fn (Page $page) => $page->where('same_renters', null));
        $this->assertDatabaseCount('renters', 1);

        $this->post('/renters', [...$form, 'different_person' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('renters', 2);
    }

    public function test_a_new_or_empty_number_is_not_asked(): void
    {
        foreach (['012 999 888', '', null] as $phone) {
            $this->post('/renters', ['name' => 'Dara', 'phone' => $phone])->assertRedirect()->assertSessionHasNoErrors();
        }
        // Two people without a phone are not the same person.
        $this->assertDatabaseCount('renters', 4);
    }

    public function test_a_new_lease_asks_and_leaves_nothing_behind(): void
    {
        $room = $this->room($this->within($this->account, fn () => $this->lease->room->building), '102');
        $form = ['renter' => 'new', 'new_name' => 'Dara', 'new_phone' => '+855 12 345 678', 'starts_on' => '2027-01-05', 'ends_on' => '', 'rent' => '50', 'currency' => 'USD', 'is_special' => false, 'certified_on' => '', 'rent_locked_until' => ''];
        $this->post("/rooms/{$room->ulid}/leases", $form)->assertSessionHasErrors('different_person')->assertSessionHas('same_renters');
        $this->assertDatabaseCount('renters', 1);
        $this->assertDatabaseCount('leases', 1);

        $this->post("/rooms/{$room->ulid}/leases", [...$form, 'renter' => $this->renter()->ulid, 'new_name' => '', 'new_phone' => ''])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('renters', 1);
        $this->assertDatabaseCount('leases', 2);
    }

    public function test_a_roommate_with_a_shared_phone_can_still_be_added(): void
    {
        $url = "/leases/{$this->lease->ulid}/occupants";
        $form = ['renter' => 'new', 'new_name' => 'Sister', 'new_phone' => '012345678', 'moved_in' => '2027-01-05'];
        $this->post($url, $form)->assertSessionHasErrors('different_person');
        $this->post($url, [...$form, 'different_person' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('lease_occupants', 2);
    }

    public function test_a_number_known_only_to_another_business_is_not_mentioned(): void
    {
        [, $stranger] = $this->business('Other');
        $this->actingAs($stranger)->post('/renters', ['name' => 'Dara', 'phone' => '012 345 678'])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('same_renters');
    }

    private function renter(): Renter
    {
        return $this->within($this->account, fn () => Renter::orderBy('id')->firstOrFail());
    }
}
