<?php

namespace App\Console\Commands;

use App\Support\MorningMessage;
use Illuminate\Console\Command;

/** Runs each morning, see routes/console.php. Running it again on the same day sends nothing twice. */
class SendMorningMessage extends Command
{
    protected $signature = 'landlords:morning';

    protected $description = 'Tell owners and managers on Telegram what to do today';

    public function handle(MorningMessage $morning): int
    {
        $this->info("Messages sent: {$morning->sendAll()}");

        return self::SUCCESS;
    }
}
