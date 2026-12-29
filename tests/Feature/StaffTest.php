<?php

namespace Tests\Feature;

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class StaffTest extends TestCase
{
    private function form(array $changes = []): array
    {
        return [...['name' => 'Dara', 'phone' => '012 777 888', 'password' => 'temporary', 'role' => 'manager', 'buildings' => []], ...$changes];
    }

    public function test_only_owners_reach_staff_settings_and_activity(): void
    {
        [$account, $owner] = $this->business();

        foreach (['/staff', '/staff/create', '/settings', '/activity'] as $url) {
            $this->actingAs($owner)->get($url)->assertOk();
            $this->actingAs($this->member($account, Role::Manager))->get($url)->assertForbidden();
            $this->actingAs($this->member($account, Role::Caretaker))->get($url)->assertForbidden();
        }
    }

    public function test_new_staff_must_change_the_password_the_owner_chose(): void
    {
        [, $owner] = $this->business();
        $this->actingAs($owner)->post('/staff', $this->form())->assertRedirect('/staff');

        $dara = User::where('phone', '+85512777888')->firstOrFail();
        $this->actingAs($dara)->get('/')->assertRedirect('/profile');
        $this->get('/profile')->assertOk();
        $this->put('/profile/password', ['current_password' => 'temporary', 'password' => 'my-own-pass', 'password_confirmation' => 'my-own-pass'])->assertRedirect('/');
        $this->get('/')->assertOk()->assertInertia(fn (Page $page) => $page->where('account.role', 'manager'));
    }

    public function test_someone_with_a_login_must_accept_and_keeps_their_password(): void
    {
        [$account, $owner] = $this->business('First');
        [, $dara] = $this->business('Dara Rooms');
        $before = $dara->fresh()->password;

        $this->actingAs($owner)->post('/staff', $this->form(['phone' => $dara->phone]))->assertSessionHasNoErrors();
        $this->assertSame($before, $dara->fresh()->password);

        $membership = $account->memberships()->where('user_id', $dara->id)->firstOrFail();
        $this->assertSame(MembershipStatus::Invited, $membership->status);

        $this->actingAs($dara)->post("/businesses/{$membership->ulid}/switch")->assertNotFound();
        $this->post("/businesses/{$membership->ulid}/accept")->assertRedirect('/');
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('account.name', 'First'));
    }

    public function test_an_invitation_can_be_declined(): void
    {
        [$account] = $this->business();
        $user = $this->member($account, Role::Manager, MembershipStatus::Invited);
        $membership = $account->memberships()->where('user_id', $user->id)->first();

        $this->actingAs($user)->get('/businesses')->assertInertia(fn (Page $page) => $page->where('businesses.0.invited', true));
        $this->post("/businesses/{$membership->ulid}/decline");
        $this->assertSame(MembershipStatus::Inactive, $membership->fresh()->status);
    }

    public function test_the_same_person_cannot_be_added_twice(): void
    {
        [$account, $owner] = $this->business();
        $manager = $this->member($account, Role::Manager);

        $this->actingAs($owner)->post('/staff', $this->form(['phone' => $manager->phone]))->assertSessionHasErrors('phone');
    }

    public function test_buildings_are_given_to_caretakers_and_removed_when_the_role_changes(): void
    {
        [$account, $owner] = $this->business();
        $building = $this->building($account);

        $this->actingAs($owner)->post('/staff', $this->form(['role' => 'caretaker', 'buildings' => [$building->ulid]]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('building_users', 1);

        $membership = $account->memberships()->where('role', 'caretaker')->firstOrFail();
        $this->get("/staff/{$membership->ulid}/edit")->assertInertia(fn (Page $page) => $page->where('member.buildings', [$building->ulid]));
        $this->put("/staff/{$membership->ulid}", ['role' => 'manager', 'active' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('building_users', 0);
    }

    public function test_owners_cannot_change_their_own_role(): void
    {
        [$account, $owner] = $this->business();
        $ulid = $account->memberships()->first()->ulid;

        $this->actingAs($owner)->put("/staff/{$ulid}", ['role' => 'caretaker', 'active' => true])->assertNotFound();
    }

    public function test_staff_can_be_turned_off(): void
    {
        [$account, $owner] = $this->business();
        $manager = $this->member($account, Role::Manager);
        $ulid = $account->memberships()->where('user_id', $manager->id)->first()->ulid;

        $this->actingAs($owner)->put("/staff/{$ulid}", ['role' => 'manager', 'active' => false])->assertSessionHasNoErrors();
        $this->actingAs($manager)->get('/')->assertRedirect('/businesses');
    }

    public function test_one_login_can_own_and_switch_between_businesses(): void
    {
        [, $owner] = $this->business('First');
        DB::table('accounts')->update(['plan_id' => DB::table('plans')->where('code', 'standard')->value('id')]); // only one can be free

        $this->actingAs($owner)->post('/businesses', ['name' => 'Second'])->assertRedirect('/');
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('account.name', 'Second'));

        $first = Account::where('name', 'First')->first()->memberships()->first();
        $this->post("/businesses/{$first->ulid}/switch");
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('account.name', 'First'));
    }

    public function test_business_settings_can_be_changed(): void
    {
        [$account, $owner] = $this->business();

        $this->actingAs($owner)->put('/settings', ['name' => 'New name', 'phone' => 'bad', 'invoice_currency' => 'KHR'])->assertSessionHasErrors('phone');
        $this->put('/settings', ['name' => 'New name', 'phone' => '023 123 456', 'invoice_currency' => 'KHR'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('accounts', ['id' => $account->id, 'name' => 'New name', 'phone' => '+85523123456', 'invoice_currency' => 'KHR']);
    }

    public function test_the_business_language_is_not_the_language_of_the_owner(): void
    {
        [$account, $owner] = $this->business();
        $owner->update(['language' => 'en']);
        $form = ['name' => 'My Rooms', 'phone' => '', 'invoice_currency' => 'USD'];

        $this->actingAs($owner)->put('/settings', [...$form, 'language' => 'fr'])->assertSessionHasErrors('language');
        $this->put('/settings', [...$form, 'language' => 'km'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/settings')->assertInertia(fn (Page $page) => $page->where('business.language', 'km')->where('locale', 'en'));

        $this->put('/settings', [...$form, 'language' => 'en'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('accounts', ['id' => $account->id, 'language' => 'en']);
        $this->assertStringContainsString('language', $this->within($account, fn () => json_encode(AuditLog::where('action', 'account.updated')->latest('id')->first()->after)));
        $this->assertSame('en', $owner->fresh()->language);
    }

    public function test_profile_and_businesses_open_with_or_without_a_business(): void
    {
        [, $owner] = $this->business('Mine');

        foreach (['/profile', '/businesses'] as $url) {
            $this->actingAs($owner)->get($url)->assertInertia(fn (Page $page) => $page->where('account.name', 'Mine'));
            $this->actingAs(User::factory()->create())->get($url)->assertInertia(fn (Page $page) => $page->where('account', null));
        }
    }
}
