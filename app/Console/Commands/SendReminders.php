<?php

namespace App\Console\Commands;

use App\Support\Reminders;
use Illuminate\Console\Command;

/** Runs each morning, see routes/console.php. Running it again on the same day sends nothing twice. */
class SendReminders extends Command
{
    protected $signature = 'invoices:remind';

    protected $description = 'Send today\'s Telegram reminders about unpaid invoices';

    public function handle(Reminders $reminders): int
    {
        $this->info("Reminders sent: {$reminders->sendAll()}");

        return self::SUCCESS;
    }
}
