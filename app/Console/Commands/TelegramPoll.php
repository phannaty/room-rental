<?php

namespace App\Console\Commands;

use App\Support\Telegram;
use App\Support\TelegramFailed;
use Illuminate\Console\Command;

class TelegramPoll extends Command
{
    protected $signature = 'telegram:poll {--once : Check one time and stop}';

    protected $description = 'Read messages to the bot on your own computer, where Telegram cannot reach a webhook';

    public function handle(Telegram $telegram): int
    {
        if (! $telegram->ready()) {
            $this->error('Set TELEGRAM_BOT_TOKEN and TELEGRAM_BOT_USERNAME first.');

            return self::FAILURE;
        }

        $offset = 0;
        $wait = $this->option('once') ? 0 : 25;
        $this->info('Waiting for messages. Press Ctrl+C to stop.');

        do {
            try {
                $updates = $telegram->call('getUpdates', ['offset' => $offset, 'timeout' => $wait, 'allowed_updates' => ['message']], timeout: $wait + 10);
            } catch (TelegramFailed $error) {
                $this->error($error->getMessage());

                return self::FAILURE;
            }

            foreach ($updates as $update) {
                $telegram->receive($update);
                $offset = $update['update_id'] + 1;
            }
        } while (! $this->option('once'));

        // Asking again with the new offset tells Telegram these are done.
        if ($offset > 0) {
            $telegram->call('getUpdates', ['offset' => $offset, 'timeout' => 0]);
        }

        return self::SUCCESS;
    }
}
