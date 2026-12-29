<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Page;
use RuntimeException;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        Route::middleware('web')->match(['get', 'post'], 'test/{status}', fn (int $status) => $status === 500 ? throw new RuntimeException('Secret detail') : abort($status));
    }

    public function test_errors_have_a_page_in_the_language_of_the_person(): void
    {
        [$account, $owner] = $this->business();
        $owner->update(['language' => 'km']);
        $this->actingAs($owner);

        foreach (['/no-such-page' => 404, '/rooms/none' => 404, '/test/429' => 429] as $url => $status) {
            $this->get($url)->assertStatus($status)->assertInertia(fn (Page $page) => $page->component('Error')->where('status', $status)->where('locale', 'km'));
        }
        $this->actingAs($this->member($account, Role::Caretaker))->get('/settings')->assertForbidden()
            ->assertInertia(fn (Page $page) => $page->component('Error')->where('status', 403));
    }

    public function test_a_guest_also_gets_the_page(): void
    {
        $this->withSession(['language' => 'en'])->get('/no-such-page')->assertNotFound()
            ->assertInertia(fn (Page $page) => $page->component('Error')->where('user', null)->where('locale', 'en'));
    }

    public function test_a_failed_form_goes_back_with_a_message(): void
    {
        foreach ([403, 404, 419, 429, 500, 503] as $status) {
            $this->from('/login')->post("/test/{$status}", [], ['X-Inertia' => 'true'])
                ->assertStatus(303)->assertRedirect('/login')->assertSessionHasErrors(['server' => (string) $status]);
        }
        $this->post('/test/404')->assertNotFound(); // not from the app, such as Telegram
    }

    public function test_the_login_page_says_when_a_login_has_ended(): void
    {
        $this->get('/renters', ['X-Inertia' => 'true'])->assertRedirect('/login')->assertSessionHasErrors(['server' => 'signed_out']);
        $this->from('/renters')->put('/profile', [], ['X-Inertia' => 'true'])->assertStatus(303)->assertRedirect('/login')->assertSessionHasErrors(['server' => 'signed_out_unsaved']);
        $this->from('/renters')->followingRedirects()->put('/profile', [], ['X-Inertia' => 'true'])
            ->assertInertia(fn (Page $page) => $page->component('Auth/Login')->where('errors.server', 'signed_out_unsaved'));
        $this->flushSession();
        $this->get('/')->assertRedirect('/login')->assertSessionHasNoErrors(); // a first visit
    }

    public function test_a_crash_shows_both_languages_and_no_details(): void
    {
        foreach ([500, 503] as $status) {
            $this->get("/test/{$status}")->assertStatus($status)->assertDontSee('Secret detail')
                ->assertSee(__("messages.error_{$status}_title", [], 'km'))->assertSee(__("messages.error_{$status}_title", [], 'en'));
        }
        $version = (string) app(HandleInertiaRequests::class)->version(request());
        $this->get('/test/500', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version])->assertStatus(500)->assertDontSee('Secret detail')->assertJsonPath('component', 'Error');
    }

    public function test_every_error_has_words(): void
    {
        foreach (['en', 'km'] as $language) {
            $words = json_decode(file_get_contents(resource_path("js/lang/{$language}.json")), true);
            foreach ([403, 404, 419, 429, 500, 503] as $status) {
                $this->assertArrayHasKey("error_{$status}_title", $words);
                $this->assertArrayHasKey("error_{$status}_text", $words);
            }
        }
    }
}
