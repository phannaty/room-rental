<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\User;
use App\Support\InvoiceMaker;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class ReminderTest extends TestCase
{
    private Account $account;

    private User $owner;

    private Invoice $invoice;

    /** 50 USD for January, due on 6 February 2027. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 03:00:00');
        config(['services.telegram' => ['token' => '1:TOKEN', 'username' => 'serei_test_bot', 'webhook_secret' => 'x']]);
        config(['inertia.ssr.enabled' => false]);
        Http::preventStrayRequests();
        [$this->account, $this->owner] = $this->business();
        $this->invoice = $this->billed($this->account, '555');
        $this->actingAs($this->owner);
    }

    public function test_reminders_go_out_on_the_three_days_only(): void
    {
        $this->works();
        $days = [];
        for ($day = 1; $day <= 28; $day++) {
            if ($this->remind(sprintf('2027-02-%02d', $day)) > 0) {
                $days[] = $day;
            }
        }
        $this->assertSame([5, 9, 16], $days);
        $this->assertSame(3, DB::table('audit_logs')->where('action', 'invoice.reminded')->count());
    }

    public function test_a_reminder_is_never_sent_twice(): void
    {
        $this->works();
        $this->assertSame(1, $this->remind('2027-02-05'));
        $this->assertSame(0, $this->remind('2027-02-05'));
        $this->assertDatabaseCount('invoice_reminders', 1);
        $this->get("/invoices/{$this->invoice->ulid}")->assertInertia(fn (Page $page) => $page->whereNot('telegram.reminded_at', null)->where('telegram.sent_at', null));
    }

    public function test_the_message_has_what_is_left_and_the_khqr_picture(): void
    {
        Storage::fake('local');
        $this->works();
        $this->post('/khqr/USD', ['file' => UploadedFile::fake()->image('qr.png')])->assertSessionHasNoErrors();
        $this->pay('20');
        DB::table('accounts')->update(['language' => 'en']);

        $this->assertSame(1, $this->remind('2027-02-09'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage') && $request['chat_id'] === '555'
            && str_contains($request['text'], 'Your invoice is late') && str_contains($request['text'], 'INV-00001')
            && str_contains($request['text'], '$30') && str_contains($request['text'], '120,000 ៛') && str_contains($request['text'], '06/02/2027')
            && str_contains($request['text'], 'already paid'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendPhoto'));
    }

    public function test_the_message_uses_the_language_for_renters(): void
    {
        $this->works();
        DB::table('accounts')->update(['language' => 'km']);
        $this->remind('2027-02-16');
        Http::assertSent(fn ($request) => str_contains($request['text'], __('messages.tg_remind_last', [], 'km')));
    }

    public function test_nothing_is_sent_when_it_should_not_be(): void
    {
        Http::fake();
        $off = [
            'reminders are off' => fn () => DB::table('accounts')->update(['reminders' => false]),
            'business is suspended' => fn () => DB::table('accounts')->update(['reminders' => true, 'status' => 'suspended']),
            'renter has no telegram' => function () {
                DB::table('accounts')->update(['status' => 'active']);
                DB::table('renters')->update(['telegram_chat_id' => null]);
            },
            'invoice is paid' => function () {
                DB::table('renters')->update(['telegram_chat_id' => '555']);
                $this->pay('50');
            },
            'invoice is voided' => function () {
                DB::table('payments')->update(['voided_at' => now()]);
                DB::table('invoices')->update(['voided_at' => now()]);
            },
        ];
        foreach ($off as $why => $change) {
            $change();
            $this->assertSame(0, $this->remind('2027-02-05'), $why);
        }
        DB::table('invoices')->update(['voided_at' => null]);
        config(['services.telegram.token' => null]);
        $this->assertSame(0, $this->remind('2027-02-05'), 'the bot is not set up');
        Http::assertNothingSent();
        $this->assertDatabaseCount('invoice_reminders', 0);
    }

    public function test_one_refused_message_does_not_stop_the_others_and_is_not_tried_again(): void
    {
        [$other] = $this->business('Other');
        $this->billed($other, '777');
        Http::fake(fn ($request) => $request['chat_id'] === '555'
            ? Http::response(['ok' => false, 'description' => 'Forbidden: bot was blocked by the user'], 403)
            : Http::response(['ok' => true, 'result' => []]));

        $this->assertSame(1, $this->remind('2027-02-05'));
        $this->assertDatabaseHas('invoice_reminders', ['invoice_id' => $this->invoice->id, 'sent_at' => null]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'invoice.reminded', 'account_id' => $this->account->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.reminded', 'account_id' => $other->id]);
        $this->assertSame(0, $this->remind('2027-02-05'));
    }

    public function test_each_business_reminds_only_its_own_renters_in_its_own_name(): void
    {
        $this->works();
        [$other] = $this->business('Other House');
        $this->billed($other, '777');
        DB::table('accounts')->where('id', $this->account->id)->update(['reminders' => false]);

        $this->assertSame(1, $this->remind('2027-02-05'));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['chat_id'] === '777' && str_contains($request['text'], 'Other House'));
        $this->assertDatabaseHas('invoice_reminders', ['account_id' => $other->id]);
    }

    public function test_only_the_owner_turns_it_on_and_a_new_business_starts_without_it(): void
    {
        [$new, $owner] = $this->business('New');
        $form = ['name' => 'New', 'phone' => '', 'invoice_currency' => 'USD'];
        $this->actingAs($owner)->get('/settings')->assertInertia(fn (Page $page) => $page->where('business.reminders', false)->where('telegram', true));
        $this->put('/settings', [...$form, 'reminders' => 'maybe'])->assertSessionHasErrors('reminders');
        $this->put('/settings', [...$form, 'reminders' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('accounts', ['id' => $new->id, 'reminders' => true]);
        $this->assertStringContainsString('reminders', DB::table('audit_logs')->where('account_id', $new->id)->where('action', 'account.updated')->value('after'));
    }

    public function test_it_runs_at_nine_in_phnom_penh(): void
    {
        $event = collect(app(Schedule::class)->events())->sole(fn ($event) => str_contains($event->command, 'invoices:remind'));
        $this->travelTo('2027-02-05 02:00:00');
        $this->assertTrue($event->isDue($this->app));
        $this->travelTo('2027-02-05 09:00:00');
        $this->assertFalse($event->isDue($this->app));
    }

    private function billed(Account $account, string $chat): Invoice
    {
        DB::table('accounts')->where('id', $account->id)->update(['exchange_rate' => 4000, 'reminders' => true]);
        $account->refresh();
        $lease = $this->lease($account, start: true);

        return $this->within($account, function () use ($lease, $chat) {
            $lease->mainRenter->connectTelegram($chat);
            app(InvoiceMaker::class)->makeAll($lease);

            return Invoice::sole();
        });
    }

    /** Run the daily command on a date, and return how many reminders it sent. */
    private function remind(string $date): int
    {
        $this->travelTo($date.' 02:00:00');
        $before = DB::table('invoice_reminders')->whereNotNull('sent_at')->count();
        $this->artisan('invoices:remind')->assertSuccessful();

        return DB::table('invoice_reminders')->whereNotNull('sent_at')->count() - $before;
    }

    private function pay(string $dollars): void
    {
        $this->post("/invoices/{$this->invoice->ulid}/payments", ['method' => 'cash', 'currency' => 'USD', 'amount' => $dollars, 'paid_on' => '2027-02-01'])->assertSessionHasNoErrors();
    }

    private function works(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);
    }
}
