<?php

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BackupAlertTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram' => ['token' => '1:TOKEN', 'username' => 'x_bot', 'webhook_secret' => 'x']]);
    }

    public function test_it_sends_the_problem_in_both_languages_without_the_database(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);
        DB::enableQueryLog();
        $this->artisan('backup:alert', ['chat' => '55', 'problem' => 'files.tgz is damaged'])->assertSuccessful();

        $this->assertSame([], DB::getQueryLog());
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['chat_id'] === '55'
            && substr_count($request['text'], 'files.tgz is damaged') === 2 && str_contains($request['text'], 'nightly backup of the server failed'));
    }

    public function test_a_test_message_does_not_say_that_the_backup_failed(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);
        $this->artisan('backup:alert', ['chat' => '55', '--test' => true])->assertSuccessful();
        Http::assertSent(fn (Request $request) => str_contains($request['text'], 'test') && ! str_contains($request['text'], 'failed.'));
    }

    public function test_it_fails_clearly_so_the_server_can_try_again(): void
    {
        Http::fake(fn () => throw new ConnectionException('https://api.telegram.org/bot1:TOKEN/sendMessage'));
        $this->artisan('backup:alert', ['chat' => '55', 'problem' => 'x'])->doesntExpectOutputToContain('TOKEN')->assertFailed();
        $this->artisan('backup:alert', ['chat' => '55'])->assertFailed();

        config(['services.telegram.token' => null]);
        $this->artisan('backup:alert', ['chat' => '55', 'problem' => 'x'])->assertFailed();
    }
}
