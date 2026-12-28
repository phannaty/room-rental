<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Phone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Until SMS or Telegram reset exists, support staff can use this. */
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
        $user->forceFill([
            'password' => $password, 'must_change_password' => true, 'remember_token' => Str::random(60),
        ])->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $user->id)->delete();
        }

        $this->info("Temporary password for {$user->name}: {$password}");

        return self::SUCCESS;
    }
}
