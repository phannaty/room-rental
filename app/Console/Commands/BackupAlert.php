<?php

namespace App\Console\Commands;

use App\Support\Telegram;
use App\Support\TelegramFailed;
use Illuminate\Console\Command;

/**
 * Called on the server by backup-check.sh when last night's backup is missing or damaged.
 * It must not use the database: that may be the thing that is broken.
 */
class BackupAlert extends Command
{
    protected $signature = 'backup:alert {chat : Telegram chat id} {problem? : What is wrong} {--test : Only check that messages arrive}';

    protected $description = 'Tell the person who runs the server that the nightly backup failed';

    public function handle(Telegram $telegram): int
    {
        if (! $telegram->ready() || (! $this->option('test') && blank($this->argument('problem')))) {
            $this->error('Set up the Telegram bot, and say what the problem is.');

            return self::FAILURE;
        }

        $key = $this->option('test') ? 'messages.backup_test' : 'messages.backup_failed';
        $text = collect(['km', 'en'])->map(fn (string $language) => __($key, ['problem' => $this->argument('problem')], $language))->join("\n\n");

        try {
            $telegram->text($this->argument('chat'), $text);
        } catch (TelegramFailed $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $this->info('Sent.');

        return self::SUCCESS;
    }
}
