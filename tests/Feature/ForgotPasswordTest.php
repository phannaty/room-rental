<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class ForgotPasswordTest extends TestCase
{
    private const NEW = ['password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'];

    private Collection $sent;

    private bool $telegramWorks = true;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram' => ['token' => '1:TOKEN', 'username' => 'serei_test_bot', 'webhook_secret' => 'hook-secret']]);
        config(['inertia.ssr.enabled' => false]);
        $this->sent = collect();
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $this->sent->push($request->data());

            return $this->telegramWorks ? Http::response(['ok' => true, 'result' => []]) : Http::response(['ok' => false, 'description' => 'blocked'], 403);
        });
    }

    public function test_a_person_connects_telegram_then_resets_the_password(): void
    {
        [, $owner] = $this->business();
        $this->actingAs($owner)->get('/profile')->assertInertia(fn (Page $page) => $page->where('telegram', ['connected' => false, 'link' => null]));

        // An unlocked phone is not enough: it needs the password.
        $this->post('/profile/telegram', ['telegram_password' => 'wrong'])->assertSessionHasErrors('telegram_password');
        $this->assertNull($owner->fresh()->telegram_code);
        $this->post('/profile/telegram', ['telegram_password' => 'password'])->assertRedirect()->assertSessionHasNoErrors();
        $code = $owner->fresh()->telegram_code;
        $this->get('/profile')->assertInertia(fn (Page $page) => $page->where('telegram.link', "https://t.me/serei_test_bot?start={$code}"));

        $this->start($code, 555);
        $this->start($code, 777); // the link works once
        $this->assertSame('555', $owner->fresh()->telegram_chat_id);
        $this->actingAs($owner->fresh())->get('/profile')->assertInertia(fn (Page $page) => $page->where('telegram', ['connected' => true, 'link' => null]));
        $this->post('/logout');

        $this->ask($owner)->assertRedirect('/forgot-password/code')->assertSessionHasNoErrors();
        $this->assertSame('555', $this->sent->last()['chat_id']);
        $this->get('/forgot-password/code')->assertOk()->assertInertia(fn (Page $page) => $page->component('Auth/Reset'));

        // A short password does not use up the code. Khmer digits work.
        $number = $this->code();
        $this->post('/forgot-password/code', ['code' => $number, 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $khmer = strtr($number, ['០', '១', '២', '៣', '៤', '៥', '៦', '៧', '៨', '៩']);
        $this->post('/forgot-password/code', ['code' => $khmer, ...self::NEW])->assertRedirect('/')->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($owner);
        $this->assertTrue(Hash::check('brand-new-pass', $owner->fresh()->password));
        $this->post('/logout');

        // The code works once.
        $this->post('/forgot-password/code', ['code' => $number, ...self::NEW])->assertRedirect('/forgot-password');
        $this->assertGuest();
    }

    public function test_the_home_page_reminds_everyone_until_they_connect(): void
    {
        [$account, $owner] = $this->business();
        $reminder = fn (User $user, bool $shown) => $this->actingAs($user->fresh())->get('/')->assertOk()
            ->assertInertia(fn (Page $page) => $page->where('remind_telegram', $shown));

        foreach ([$owner, $this->member($account, Role::Manager), $this->member($account, Role::Caretaker)] as $user) {
            $reminder($user, true);
            $user->connectTelegram('555');
            $reminder($user, false);
        }

        $owner->disconnectTelegram();
        $reminder($owner, true);
        config(['services.telegram.token' => null]); // no bot, nothing to connect to
        $reminder($owner, false);
        config(['services.telegram.token' => '1:TOKEN']);
        $owner->forceFill(['is_admin' => true])->save();
        $reminder($owner, false);
    }

    public function test_every_number_gets_the_same_answer(): void
    {
        $linked = $this->linked();
        $unlinked = User::factory()->create();
        $admin = $this->linked('999');
        $admin->forceFill(['is_admin' => true])->save();

        foreach ([$linked->phone, $unlinked->phone, $admin->phone, '+85599999999'] as $phone) {
            $this->post('/forgot-password', ['phone' => $phone])->assertRedirect('/forgot-password/code')->assertSessionHasNoErrors();
            $this->post('/forgot-password/code', ['code' => '12', ...self::NEW])->assertSessionHasErrors(['code' => __('messages.password_code_wrong')]);
        }
        $this->assertSame(['555'], $this->sent->pluck('chat_id')->all());

        // The limit counts the same way for a number without a login.
        foreach ([$linked->phone, '+85599999999'] as $phone) {
            foreach (range(1, 4) as $_) {
                $this->post('/forgot-password', ['phone' => $phone])->assertSessionHasNoErrors();
            }
            $this->post('/forgot-password', ['phone' => $phone])->assertSessionHasErrors('phone');
        }
        $this->post('/forgot-password', ['phone' => '12'])->assertSessionHasErrors('phone');
    }

    public function test_a_code_stops_after_a_few_tries_or_minutes(): void
    {
        $user = $this->linked();
        $this->ask($user);
        $code = $this->code();
        foreach (range(1, 5) as $_) {
            $this->post('/forgot-password/code', ['code' => '12', ...self::NEW])->assertSessionHasErrors('code');
        }
        $this->post('/forgot-password/code', ['code' => $code, ...self::NEW])->assertSessionHasErrors('code');

        $this->ask($user);
        $code = $this->code();
        $this->travel(11)->minutes();
        $this->post('/forgot-password/code', ['code' => $code, ...self::NEW])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_a_code_only_works_for_its_own_number(): void
    {
        $mine = $this->linked();
        $other = $this->linked('777');
        $this->ask($mine);
        $code = $this->code();
        $this->ask($other);
        if ($this->code() === $code) {
            $this->markTestSkipped('Both codes are the same by chance.');
        }

        $this->post('/forgot-password/code', ['code' => $code, ...self::NEW])->assertSessionHasErrors('code');
        $this->assertTrue(Hash::check('password', $other->fresh()->password));
    }

    public function test_a_reset_signs_out_every_other_device(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->linked();
        DB::table('sessions')->insert(['id' => 'old-phone', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $token = $user->remember_token;

        $this->ask($user);
        $this->post('/forgot-password/code', ['code' => $this->code(), ...self::NEW])->assertRedirect('/')->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'old-phone']);
        $this->assertNotSame($token, $user->fresh()->remember_token);
    }

    public function test_a_telegram_failure_shows_nothing_and_makes_no_code(): void
    {
        $user = $this->linked();
        $this->telegramWorks = false;
        $this->ask($user)->assertRedirect('/forgot-password/code')->assertSessionHasNoErrors();
        $this->post('/forgot-password/code', ['code' => $this->code(), ...self::NEW])->assertSessionHasErrors('code');
    }

    public function test_admins_cannot_use_it(): void
    {
        $admin = $this->linked();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->get('/profile')->assertInertia(fn (Page $page) => $page->where('telegram', null));
        $this->post('/profile/telegram', ['telegram_password' => 'password'])->assertNotFound();
        $this->delete('/profile/telegram')->assertNotFound();
        $this->assertSame('555', $admin->fresh()->telegram_chat_id);
    }

    public function test_becoming_an_admin_removes_a_telegram_from_the_profile_page(): void
    {
        $user = $this->linked();
        $this->artisan('user:admin', ['phone' => $user->phone])->expectsConfirmation("This number belongs to \"{$user->name}\", who joined on {$user->created_at->toDateString()}. Make them an admin?", 'yes')->assertSuccessful();
        $this->assertTrue($user->fresh()->is_admin);
        $this->assertNull($user->fresh()->telegram_chat_id);
    }

    public function test_a_person_can_disconnect(): void
    {
        $user = $this->linked();
        $this->actingAs($user)->delete('/profile/telegram')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->telegram_chat_id);
    }

    public function test_someone_with_a_temporary_password_must_change_it_before_connecting(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);
        $this->actingAs($user)->post('/profile/telegram', ['telegram_password' => 'password'])->assertRedirect('/profile');
        $this->assertNull($user->fresh()->telegram_code);
    }

    private function linked(string $chat = '555'): User
    {
        $user = User::factory()->create();
        $user->connectTelegram($chat);

        return $user;
    }

    private function ask(User $user)
    {
        return $this->post('/forgot-password', ['phone' => $user->phone]);
    }

    private function code(): string
    {
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $this->sent->last()['text'], $found));

        return $found[1];
    }

    private function start(string $code, int $chat): void
    {
        $this->postJson('/telegram/webhook', ['message' => ['chat' => ['id' => $chat, 'type' => 'private'], 'text' => "/start {$code}"]], ['X-Telegram-Bot-Api-Secret-Token' => 'hook-secret'])->assertNoContent();
    }
}
