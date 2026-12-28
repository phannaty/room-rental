<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Phone;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** For people who forgot their password and did not connect Telegram, and for admins. */
class ResetPassword extends Command
{
    protected $signature = 'user:reset-password {phone}';

    protected $description = 'Give a user a temporary password that they must change';

    public function handle(): int
    {
        $user = User::where('phone', Phone::normalize($this->argument('phone')) ?? '')->first();

        if (! $user) {
            $this->error('No user has that phone number.');

            return self::FAILURE;
        }

        $password = Str::password(12, symbols: false);
        $user->changePassword($password, temporary: true);

        $this->info("Temporary password for {$user->name}: {$password}");

        return self::SUCCESS;
    }
}
