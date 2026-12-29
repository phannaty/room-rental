<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Renter;
use App\Support\InvoiceMaker;
use App\Support\Telegram;
use App\Support\TelegramFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class TelegramTest extends TestCase
{
    private const SECRET = 'a-long-secret-for-the-webhook';

    private Account $account;

    private Lease $lease;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 03:00:00');
        config(['services.telegram' => ['token' => '1:TOKEN', 'username' => 'serei_test_bot', 'webhook_secret' => self::SECRET]]);
        config(['inertia.ssr.enabled' => false]); // it would call the dev server
        Http::preventStrayRequests();
        [$this->account, $owner] = $this->business();
        DB::table('accounts')->update(['exchange_rate' => 4000]);
        $this->account->refresh();
        $this->lease = $this->lease($this->account, start: true);
        $this->invoice = $this->within($this->account, function () {
            app(InvoiceMaker::class)->makeAll($this->lease);

            return Invoice::sole();
        });
        $this->actingAs($owner);
    }

    public function test_a_renter_connects_with_a_link_that_works_once(): void
    {
        $this->works();
        $code = $this->invite();
        $this->get('/renters/'.$this->renter()->ulid)->assertInertia(fn (Page $page) => $page->where('telegram.link', "https://t.me/serei_test_bot?start={$code}"));

        $this->message("/start {$code}", 555)->assertNoContent();
        $this->assertSame('555', $this->renter()->telegram_chat_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'renter.telegram_connected', 'account_id' => $this->account->id]);

        $this->message("/start {$code}", 777);
        $this->assertSame('555', $this->renter()->telegram_chat_id);

        $this->message('/stop', 555);
        $this->assertNull($this->renter()->telegram_chat_id);
    }

    public function test_old_links_and_groups_do_not_connect(): void
    {
        $this->works();
        $code = $this->invite();
        $this->message("/start {$code}", -100, 'group');
        $this->assertNull($this->renter()->telegram_chat_id);

        $this->travel(8)->days();
        $this->message("/start {$code}", 555);
        $this->assertNull($this->renter()->telegram_chat_id);
    }

    public function test_the_webhook_needs_the_secret(): void
    {
        $this->works();
        $code = $this->invite();
        $body = ['message' => ['text' => "/start {$code}", 'chat' => ['id' => 5, 'type' => 'private']]];

        $this->postJson('/telegram/webhook', $body)->assertForbidden();
        $this->postJson('/telegram/webhook', $body, ['X-Telegram-Bot-Api-Secret-Token' => 'wrong'])->assertForbidden();
        config(['services.telegram.webhook_secret' => null]);
        $this->postJson('/telegram/webhook', $body, ['X-Telegram-Bot-Api-Secret-Token' => ''])->assertForbidden();
        $this->assertNull($this->renter()->telegram_chat_id);
    }

    public function test_an_invoice_is_sent_with_the_khqr_picture(): void
    {
        Storage::fake('local');
        $this->works();
        $this->post('/khqr/USD', ['file' => UploadedFile::fake()->image('qr.png')])->assertSessionHasNoErrors();
        $this->send()->assertSessionHasErrors('telegram'); // not connected
        $this->connect();
        $this->send()->assertRedirect()->assertSessionHasNoErrors();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage') && $request['chat_id'] === '555'
            && str_contains($request['text'], 'INV-00001') && str_contains($request['text'], '$50') && str_contains($request['text'], '200,000 ៛'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendPhoto') && $request->isMultipart());
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.sent']);
        $this->get("/invoices/{$this->invoice->ulid}")->assertInertia(fn (Page $page) => $page->where('telegram.connected', true)->whereNot('telegram.sent_at', null));
    }

    public function test_an_invoice_is_sent_in_the_language_from_settings(): void
    {
        $this->works();
        $this->connect();

        foreach (['km', 'en'] as $language) {
            $this->put('/settings', ['name' => 'My Rooms', 'phone' => '', 'invoice_currency' => 'USD', 'exchange_rate' => '4000', 'language' => $language])->assertSessionHasNoErrors();
            $this->send()->assertRedirect()->assertSessionHasNoErrors();
            Http::assertSent(fn ($request) => str_contains($request['text'] ?? '', 'INV-00001') && str_contains($request['text'], __('messages.tg_rent', [], $language)));
        }
        $this->assertNotSame(__('messages.tg_rent', [], 'km'), __('messages.tg_rent', [], 'en'));
    }

    public function test_a_refused_message_is_not_logged_as_sent(): void
    {
        $this->connect();
        Http::fake(['*' => Http::response(['ok' => false, 'description' => 'Forbidden: bot was blocked by the user'], 403)]);
        $this->send()->assertSessionHasErrors('telegram');
        $this->assertDatabaseMissing('audit_logs', ['action' => 'invoice.sent']);
    }

    public function test_errors_never_contain_the_bot_token(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error for https://api.telegram.org/bot1:TOKEN/sendMessage'));

        try {
            app(Telegram::class)->text('5', 'Hello');
            $this->fail('It should fail.');
        } catch (TelegramFailed $error) {
            $this->assertStringNotContainsString('TOKEN', $error->getMessage());
            $this->assertNull($error->getPrevious());
        }
    }

    public function test_telegram_is_hidden_until_it_is_set_up(): void
    {
        config(['services.telegram.token' => null]);
        $this->get('/renters/'.$this->renter()->ulid)->assertOk()->assertInertia(fn (Page $page) => $page->where('telegram', null));
        $this->post('/renters/'.$this->renter()->ulid.'/telegram')->assertNotFound();
        $this->artisan('telegram:poll', ['--once' => true])->assertFailed();
    }

    public function test_messages_can_be_read_without_a_webhook(): void
    {
        $code = $this->invite();
        $update = ['update_id' => 9, 'message' => ['text' => "/start {$code}", 'chat' => ['id' => 555, 'type' => 'private']]];
        Http::fake([
            '*/getUpdates' => Http::sequence()->push(['ok' => true, 'result' => [$update]])->push(['ok' => true, 'result' => []]),
            '*/sendMessage' => Http::response(['ok' => true, 'result' => []]),
        ]);
        $this->artisan('telegram:poll', ['--once' => true])->assertSuccessful();
        $this->assertSame('555', $this->renter()->telegram_chat_id);
        Http::assertSent(fn ($request) => ($request['offset'] ?? null) === 10);
    }

    private function works(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);
    }

    private function renter(): Renter
    {
        return $this->within($this->account, fn () => Renter::sole());
    }

    private function invite(): string
    {
        $this->post('/renters/'.$this->renter()->ulid.'/telegram')->assertRedirect()->assertSessionHasNoErrors();

        return $this->renter()->telegram_code;
    }

    private function connect(): void
    {
        $this->within($this->account, fn () => $this->renter()->connectTelegram('555'));
    }

    private function message(string $text, int $chat, string $type = 'private')
    {
        return $this->postJson('/telegram/webhook', ['message' => ['text' => $text, 'chat' => ['id' => $chat, 'type' => $type]]], ['X-Telegram-Bot-Api-Secret-Token' => self::SECRET]);
    }

    private function send()
    {
        return $this->post("/invoices/{$this->invoice->ulid}/telegram");
    }
}
