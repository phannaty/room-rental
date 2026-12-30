<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Account;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private array $form = [
        'name' => 'Sokha', 'business' => 'Sokha Rooms', 'phone' => '012 345 678',
        'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
    ];

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertInertia(fn (Page $page) => $page->component('Auth/Login'));
        $this->get('/register')->assertOk();
    }

    public function test_registering_creates_a_business_on_the_free_plan(): void
    {
        $this->post('/register', $this->form)->assertRedirect('/');

        $user = User::firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('+85512345678', $user->phone);
        $this->assertSame('free', Account::firstOrFail()->plan->code);
        $this->get('/')->assertInertia(fn (Page $page) => $page
            ->where('account.name', 'Sokha Rooms')->where('account.role', 'owner')->where('full_plan', null));
    }

    public function test_the_same_phone_cannot_register_twice_in_another_format(): void
    {
        User::factory()->create(['phone' => '+85512345678']);

        $this->post('/register', $this->form)->assertSessionHasErrors('phone');
        $this->assertSame(0, Account::count());
    }

    public function test_a_bad_phone_number_is_refused(): void
    {
        $this->post('/register', [...$this->form, 'phone' => '123'])->assertSessionHasErrors('phone');
    }

    public function test_login_accepts_any_way_of_writing_the_phone(): void
    {
        $user = User::factory()->create(['phone' => '+85512345678']);

        $this->post('/login', ['phone' => '+855 12 345 678', 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_stops_after_five_wrong_passwords(): void
    {
        User::factory()->create(['phone' => '+85512345678']);

        foreach (range(1, 5) as $_) {
            $this->post('/login', ['phone' => '012345678', 'password' => 'wrong'])->assertSessionHasErrors('phone');
        }

        $this->post('/login', ['phone' => '012345678', 'password' => 'password'])->assertSessionHasErrors('phone');
        $this->assertGuest();
    }

    public function test_logging_out(): void
    {
        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_changing_the_password_needs_the_current_one(): void
    {
        $user = User::factory()->create();
        $new = ['password' => 'new-password', 'password_confirmation' => 'new-password'];

        $this->actingAs($user)->put('/profile/password', ['current_password' => 'wrong', ...$new])->assertSessionHasErrors('current_password');
        $this->put('/profile/password', ['current_password' => 'password', ...$new])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_language_can_be_changed_before_and_after_login(): void
    {
        $this->post('/language', ['language' => 'km']);
        $this->get('/login')->assertInertia(fn (Page $page) => $page->where('locale', 'km'));

        $user = User::factory()->create(['language' => 'km']);
        $this->actingAs($user)->post('/language', ['language' => 'en']);
        $this->assertSame('en', $user->fresh()->language);
        $this->post('/language', ['language' => 'fr'])->assertSessionHasErrors('language');
    }

    public function test_the_reset_command_forces_a_new_password(): void
    {
        $user = User::factory()->create(['phone' => '+85512345678']);

        $this->artisan('user:reset-password', ['phone' => '012 345 678'])->assertSuccessful();

        $this->assertTrue($user->fresh()->must_change_password);
        $this->assertFalse(Hash::check('password', $user->fresh()->password));
        $this->artisan('user:reset-password', ['phone' => '099999999'])->assertFailed();
    }

    public function test_each_person_can_own_one_free_business(): void
    {
        [$account, $owner] = $this->business();
        $this->actingAs($owner)->get('/businesses')->assertInertia(fn (Page $page) => $page->where('can_create', false));
        $this->post('/businesses', ['name' => 'Second'])->assertSessionHasErrors('name');
        DB::table('accounts')->update(['status' => 'suspended']);
        $this->post('/businesses', ['name' => 'Second'])->assertSessionHasErrors('name');
        $this->assertDatabaseCount('accounts', 1);

        // On a bigger plan, they can open one more.
        DB::table('accounts')->update(['status' => 'active', 'plan_id' => DB::table('plans')->where('code', 'standard')->value('id')]);
        $this->post('/businesses', ['name' => 'Second'])->assertRedirect('/')->assertSessionHasNoErrors();
        $this->post('/businesses', ['name' => 'Third'])->assertSessionHasErrors('name');

        // Staff of somebody else can open their own.
        $this->actingAs($this->member($account, Role::Manager))->post('/businesses', ['name' => 'Mine'])->assertRedirect('/')->assertSessionHasNoErrors();
    }
}
