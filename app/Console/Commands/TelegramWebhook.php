<?php

namespace App\Console\Commands;

use App\Support\Telegram;
use App\Support\TelegramFailed;
use Illuminate\Console\Command;

class TelegramWebhook extends Command
{
    protected $signature = 'telegram:webhook';

    protected $description = 'Tell Telegram to send messages to this site (live server, https only)';

    public function handle(Telegram $telegram): int
    {
        $url = route('telegram.webhook');
        $secret = (string) config('services.telegram.webhook_secret');

        if (! $telegram->ready() || ! str_starts_with($url, 'https://') || ! preg_match('/^[A-Za-z0-9_-]{20,256}$/', $secret)) {
            $this->error('Set TELEGRAM_BOT_TOKEN, TELEGRAM_BOT_USERNAME, an https APP_URL, and a TELEGRAM_WEBHOOK_SECRET of 20 or more letters and digits.');

            return self::FAILURE;
        }

        try {
            $telegram->call('setWebhook', ['url' => $url, 'secret_token' => $secret, 'allowed_updates' => ['message']]);
        } catch (TelegramFailed $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
        $this->info('Telegram now sends messages to '.$url);

        return self::SUCCESS;
    }
}
