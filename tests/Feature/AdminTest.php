<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Http\Middleware\ResolveAccount;
use App\Models\Account;
use App\Models\Document;
use App\Models\Plan;
use App\Models\User;
use App\Support\AdminCode;
use App\Support\Telegram;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class AdminTest extends TestCase
{
    public function test_only_an_admin_can_open_the_admin_pages(): void
    {
        [$account, $owner] = $this->business();
        $paths = [['get', '/admin'], ['get', "/admin/landlords/{$account->ulid}"], ['put', "/admin/landlords/{$account->ulid}/plan"],
            ['post', "/admin/landlords/{$account->ulid}/suspend"], ['post', "/admin/landlords/{$account->ulid}/reopen"], ['post', "/admin/landlords/{$account->ulid}/open"], ['post', '/admin/leave']];

        foreach ($paths as [$method, $path]) {
            $this->$method($path)->assertRedirect('/login');
        }
        foreach ([$owner, $this->member($account, Role::Manager), $this->member($account, Role::Caretaker)] as $user) {
            foreach ($paths as [$method, $path]) {
                $this->actingAs($user)->$method($path, ['plan' => 'standard', 'reason' => 'x'])->assertForbidden();
            }
        }
        $this->assertDatabaseHas('accounts', ['id' => $account->id, 'status' => 'active', 'plan_id' => Plan::free()->id]);
    }

    public function test_nobody_can_make_themselves_an_admin(): void
    {
        $this->post('/register', ['name' => 'X', 'business' => 'X', 'phone' => '012 555 444', 'password' => 'password1', 'password_confirmation' => 'password1', 'is_admin' => true])->assertRedirect();
        $this->put('/profile', ['name' => 'X', 'is_admin' => true]);
        $this->assertDatabaseHas('users', ['phone' => '+85512555444']);
        $this->assertDatabaseMissing('users', ['is_admin' => true]);
    }

    public function test_an_admin_sees_every_landlord_and_can_search(): void
    {
        [$first, $owner] = $this->business('Sokha Rooms');
        $this->business('Riverside');
        $building = $this->building($first);
        $this->room($building);
        $this->room($building, '102', 'retired');

        $this->actingAs($this->admin())->get('/')->assertRedirect('/admin');
        $this->get('/admin')->assertInertia(fn (Page $page) => $page->has('landlords', 2)->where('totals.all', 2)
            ->where('landlords.1.name', 'Sokha Rooms')->where('landlords.1.rooms', 1)->where('landlords.1.owners.0.name', $owner->name));
        $this->get('/admin?q=sokha')->assertInertia(fn (Page $page) => $page->has('landlords', 1));
        $this->get('/admin?q='.substr($owner->phone, 4))->assertInertia(fn (Page $page) => $page->has('landlords', 1)->where('landlords.0.name', 'Sokha Rooms'));
        $this->get("/admin/landlords/{$first->ulid}")->assertInertia(fn (Page $page) => $page->where('landlord.buildings', 1)->where('landlord.rooms', 1)->where('landlord.room_limit', null)->where('landlord.free_until', Account::freeMonthsEnd())->has('plans', 2));
    }

    public function test_an_admin_must_open_a_business_before_seeing_inside_it(): void
    {
        [$account] = $this->business();
        $lease = $this->lease($account, start: true);
        [$room, $renter] = $this->within($account, fn () => [$lease->room, $lease->mainRenter]);
        $paths = ['/', "/rooms/{$room->ulid}", "/renters/{$renter->ulid}", "/leases/{$lease->ulid}", '/renters', '/debts', '/settings', '/activity'];

        $admin = $this->admin();
        foreach ($paths as $path) {
            $this->actingAs($admin)->get($path)->assertRedirect('/admin');
        }

        // An admin with their own business sees only that business.
        $this->actingAs($admin)->post('/businesses', ['name' => 'Mine'])->assertRedirect('/');
        foreach (array_slice($paths, 1, 3) as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->get('/renters')->assertInertia(fn (Page $page) => $page->has('renters', 0));
    }

    public function test_an_admin_can_open_a_business_and_do_everything_an_owner_can(): void
    {
        Storage::fake('local');
        [$account, $owner] = $this->business('Sokha Rooms');
        [$other] = $this->business('Other');
        $lease = $this->lease($account, start: true);
        $hidden = $this->lease($other, start: true);
        $renter = $this->within($account, fn () => $lease->mainRenter);
        $admin = $this->admin();

        $this->actingAs($admin)->post("/admin/landlords/{$account->ulid}/open")->assertRedirect('/');
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('account.name', 'Sokha Rooms')->where('account.support', true)->has('buildings', 1));
        foreach (["/leases/{$lease->ulid}", "/renters/{$renter->ulid}/edit", '/renters', '/debts', '/settings', '/activity', '/staff', '/profile', '/businesses'] as $path) {
            $this->get($path)->assertOk();
        }
        $this->get("/leases/{$hidden->ulid}")->assertNotFound(); // only the opened business

        $this->put("/renters/{$renter->ulid}", ['name' => 'Fixed name'])->assertRedirect()->assertSessionHasNoErrors();
        $this->put('/settings', ['name' => 'Sokha Rooms', 'phone' => '', 'invoice_currency' => 'USD', 'exchange_rate' => '4000'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post("/leases/{$lease->ulid}/documents", ['file' => UploadedFile::fake()->image('signed.jpg')])->assertRedirect()->assertSessionHasNoErrors();
        $document = $this->within($account, fn () => Document::sole());
        $this->delete("/documents/{$document->ulid}")->assertRedirect()->assertSessionHasNoErrors();

        // The landlord sees who did it, and the admin never becomes staff.
        foreach (['account.support_opened', 'renter.updated', 'account.updated', 'document.deleted'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action, 'account_id' => $account->id, 'user_id' => $admin->id]);
        }
        $this->assertDatabaseMissing('account_users', ['user_id' => $admin->id]);
        $this->get('/staff')->assertInertia(fn (Page $page) => $page->has('staff', 1)->where('staff.0.is_me', false));

        $this->post('/admin/leave')->assertRedirect("/admin/landlords/{$account->ulid}");
        $this->get("/leases/{$lease->ulid}")->assertRedirect('/admin');
    }

    public function test_help_stops_when_the_admin_role_is_removed_or_another_business_is_chosen(): void
    {
        [$account, $owner] = $this->business();
        $admin = $this->admin();
        $this->actingAs($admin)->post('/businesses', ['name' => 'Mine']);
        $this->post("/admin/landlords/{$account->ulid}/open");
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('account.support', true));
        $this->post('/businesses/'.$admin->memberships()->first()->ulid.'/switch');
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('account.name', 'Mine')->where('account.support', false));

        $this->post("/admin/landlords/{$account->ulid}/open");
        $admin->forceFill(['is_admin' => false])->save();
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('account.name', 'Mine')->where('account.support', false));

        // A landlord cannot use it, even with the key in their session.
        [$other] = $this->business('Other');
        $this->actingAs($owner)->post("/admin/landlords/{$other->ulid}/open")->assertForbidden();
        $this->withSession([ResolveAccount::SUPPORT => $other->id])->get('/')->assertInertia(fn (Page $page) => $page->where('account.name', 'My Rooms'));
    }

    public function test_an_admin_changes_the_plan_and_the_landlord_sees_it(): void
    {
        [$account, $owner] = $this->business();
        $url = "/admin/landlords/{$account->ulid}";

        $this->actingAs($this->admin())->put("{$url}/plan", ['plan' => 'gold'])->assertSessionHasErrors('plan');
        $this->put("{$url}/plan", ['plan' => 'standard'])->assertRedirect()->assertSessionHasNoErrors();
        $this->put("{$url}/plan", ['plan' => 'standard'])->assertRedirect(); // nothing changed, nothing logged
        $this->get($url)->assertInertia(fn (Page $page) => $page->where('landlord.plan_code', 'standard')->where('logs.0.before', 'Free')->where('logs.0.after', 'Standard'));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'account.plan_changed')->count());

        $this->actingAs($owner)->get('/')->assertInertia(fn (Page $page) => $page->where('full_plan', null)->missing('usage'));
        $this->get('/activity')->assertInertia(fn (Page $page) => $page->where('logs.0.action', 'account.plan_changed')->where('logs.0.user', 'Admin'));
    }

    public function test_a_suspended_business_is_closed_until_it_is_reopened(): void
    {
        [$account, $owner] = $this->business();
        [$other, $otherOwner] = $this->business('Other');
        $url = "/admin/landlords/{$account->ulid}";
        $admin = $this->admin();

        $this->actingAs($admin)->post("{$url}/suspend")->assertSessionHasErrors('reason');
        $this->post("{$url}/suspend", ['reason' => 'Not paid'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/admin')->assertInertia(fn (Page $page) => $page->where('totals.suspended', 1));

        $this->actingAs($owner)->get('/')->assertRedirect('/businesses');
        $this->get('/businesses')->assertInertia(fn (Page $page) => $page->where('businesses.0.suspended', true));
        $membership = $owner->memberships()->first();
        $this->post("/businesses/{$membership->ulid}/switch")->assertNotFound();
        $this->actingAs($otherOwner)->get('/')->assertOk();

        $this->actingAs($admin)->post("{$url}/reopen")->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($owner)->get('/')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.suspended', 'account_id' => $account->id, 'user_id' => $admin->id]);
    }

    public function test_the_command_makes_and_removes_an_admin(): void
    {
        $this->assertSame(0, Artisan::call('user:admin', ['phone' => '098 000 111', '--name' => 'Boss']));
        preg_match('/password: (\S+)/', Artisan::output(), $found);
        $this->assertDatabaseHas('users', ['phone' => '+85598000111', 'is_admin' => true, 'must_change_password' => true]);
        $this->post('/login', ['phone' => '098000111', 'password' => $found[1]])->assertRedirect();
        $this->get('/admin')->assertRedirect('/profile'); // a new password first

        $this->artisan('user:admin', ['phone' => '098 000 111', '--remove' => true])->assertSuccessful();
        $this->assertDatabaseMissing('users', ['is_admin' => true]);
        $this->artisan('user:admin', ['phone' => 'abc'])->assertFailed();
    }

    public function test_the_command_asks_before_using_an_existing_login(): void
    {
        $user = User::factory()->create(['name' => 'Dara']);
        $question = "This number belongs to \"Dara\", who joined on {$user->created_at->toDateString()}. Make them an admin?";
        $this->artisan('user:admin', ['phone' => $user->phone])->expectsConfirmation($question, 'no')->assertFailed();
        $this->assertFalse($user->fresh()->is_admin);
        $this->artisan('user:admin', ['phone' => $user->phone])->expectsConfirmation($question, 'yes')->assertSuccessful();
        $this->assertTrue($user->fresh()->is_admin);
    }

    public function test_admin_pages_need_a_code_from_telegram(): void
    {
        $sent = $this->bot();
        [$account] = $this->business();
        $admin = $this->admin(passed: false);
        $admin->forceFill(['telegram_chat_id' => '900'])->save();
        $this->actingAs($admin);

        foreach (['/admin', "/admin/landlords/{$account->ulid}"] as $path) {
            $this->get($path)->assertRedirect('/admin/code');
        }
        $this->post("/admin/landlords/{$account->ulid}/open")->assertRedirect('/admin/code');
        $this->withSession([ResolveAccount::SUPPORT => $account->id])->get('/settings')->assertRedirect('/admin'); // not let in

        $this->post('/admin/code/check', ['code' => '000000'])->assertSessionHasErrors('code'); // none was sent
        $this->post('/admin/code')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('900', $sent->last()['chat_id']);
        $code = $this->codeIn($sent->last()['text']);
        $this->post('/admin/code/check', ['code' => $code === '111111' ? '222222' : '111111'])->assertSessionHasErrors('code');
        $this->post('/admin/code/check', ['code' => $code])->assertRedirect('/admin')->assertSessionHasNoErrors();
        $this->get('/admin')->assertOk();

        // A code works once, and another session needs its own.
        $this->flushSession();
        $this->actingAs($admin)->get('/admin')->assertRedirect('/admin/code');
        $this->post('/admin/code/check', ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_a_code_stops_after_a_few_tries_or_minutes(): void
    {
        $sent = $this->bot();
        $admin = $this->admin(passed: false);
        $admin->forceFill(['telegram_chat_id' => '900'])->save();
        $this->actingAs($admin)->post('/admin/code');
        $code = $this->codeIn($sent->last()['text']);
        foreach (range(1, 5) as $try) {
            $this->post('/admin/code/check', ['code' => '12']);
        }
        $this->post('/admin/code/check', ['code' => $code])->assertSessionHasErrors('code');

        $this->post('/admin/code');
        $code = $this->codeIn($sent->last()['text']);
        $this->travel(6)->minutes();
        $this->post('/admin/code/check', ['code' => $code])->assertSessionHasErrors('code');

        foreach (range(1, 3) as $more) {
            $this->post('/admin/code')->assertSessionHasNoErrors();
        }
        $this->post('/admin/code')->assertSessionHasErrors('code'); // the sixth in one hour
        $this->assertCount(5, $sent);
    }

    public function test_an_admins_telegram_is_linked_only_by_the_command(): void
    {
        $this->bot();
        $admin = $this->admin(passed: false);
        $this->actingAs($admin)->get('/admin/code')->assertInertia(fn (Page $page) => $page->where('can_send', false));
        $this->post('/admin/code')->assertNotFound();

        $this->assertSame(0, Artisan::call('user:admin', ['phone' => $admin->phone, '--telegram' => true]));
        preg_match('/start=(\w{40})/', Artisan::output(), $found);
        app(Telegram::class)->receive(['message' => ['text' => "/start {$found[1]}", 'chat' => ['id' => 900, 'type' => 'private']]]);
        $this->assertSame('900', $admin->fresh()->telegram_chat_id);
        app(Telegram::class)->receive(['message' => ['text' => "/start {$found[1]}", 'chat' => ['id' => 666, 'type' => 'private']]]);
        app(Telegram::class)->receive(['message' => ['text' => '/stop', 'chat' => ['id' => 900, 'type' => 'private']]]);
        $this->assertSame('900', $admin->fresh()->telegram_chat_id);

        $this->artisan('user:admin', ['phone' => User::factory()->create()->phone, '--telegram' => true])->assertFailed();
        $this->artisan('user:admin', ['phone' => $admin->phone, '--remove' => true])->assertSuccessful();
        $this->assertNull($admin->fresh()->telegram_chat_id);
    }

    /** A fake bot. Returns the messages it sent. */
    private function bot(): Collection
    {
        config(['services.telegram' => ['token' => '1:T', 'username' => 'x_bot', 'webhook_secret' => null], 'inertia.ssr.enabled' => false]);
        $sent = collect();
        Http::fake(function ($request) use ($sent) {
            $sent->push($request->data());

            return Http::response(['ok' => true, 'result' => []]);
        });

        return $sent;
    }

    private function codeIn(string $text): string
    {
        preg_match('/\b\d{6}\b/', $text, $found);

        return $found[0];
    }

    private function admin(bool $passed = true): User
    {
        $admin = tap(User::factory()->create(['name' => 'Admin']), fn (User $user) => $user->forceFill(['is_admin' => true])->save());
        $admin = $admin->fresh(); // with every column, as in a real request
        if ($passed) {
            $this->withSession([AdminCode::SESSION => $admin->id]);
        }

        return $admin;
    }
}
