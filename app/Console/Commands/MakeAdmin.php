<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Phone;
use App\Support\Telegram;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** The only way to become an admin. There is no page for it, on purpose. */
class MakeAdmin extends Command
{
    protected $signature = 'user:admin {phone} {--name=Admin : Name for a new login} {--telegram : Make a new Telegram link for an admin} {--remove : Take the admin role away}';

    protected $description = 'Let a person manage all landlords, or stop them';

    public function handle(Telegram $telegram): int
    {
        $phone = Phone::normalize($this->argument('phone'));

        if (! $phone) {
            $this->error('This is not a phone number.');

            return self::FAILURE;
        }

        $user = User::where('phone', $phone)->first();

        if ($this->option('remove')) {
            $user?->forceFill(['is_admin' => false, 'telegram_chat_id' => null, 'telegram_code' => null, 'telegram_code_expires_at' => null])->save();
            $this->info($user ? "{$user->name} is no longer an admin." : 'No user has that phone number.');

            return $user ? self::SUCCESS : self::FAILURE;
        }

        if ($this->option('telegram')) {
            if (! $user?->is_admin || ! $telegram->ready()) {
                $this->error($user?->is_admin ? 'Set TELEGRAM_BOT_TOKEN and TELEGRAM_BOT_USERNAME in .env first.' : 'This person is not an admin.');

                return self::FAILURE;
            }

            return $this->showLink($user, $telegram);
        }

        if ($user) {
            // Phone numbers are not verified, so somebody else may have registered this one.
            if (! $this->confirm("This number belongs to \"{$user->name}\", who joined on {$user->created_at->toDateString()}. Make them an admin?")) {
                return self::FAILURE;
            }
            if ($user->must_change_password) {
                $this->error('They still use a temporary password that somebody else knows. They must change it first.');

                return self::FAILURE;
            }
            // A Telegram they connected on their profile does not count: only the link below does.
            $user->disconnectTelegram();
            $user->forceFill(['is_admin' => true])->save();
            $this->info("{$user->name} is now an admin.");

            return $this->showLink($user, $telegram);
        }

        $password = Str::password(12, symbols: false);
        $user = new User(['name' => $this->option('name'), 'phone' => $phone, 'password' => $password, 'language' => app()->getLocale(), 'must_change_password' => true]);
        $user->forceFill(['is_admin' => true])->save();
        $this->info("New admin {$user->name}. Temporary password: {$password}");

        return $this->showLink($user, $telegram);
    }

    /** Admin pages stay closed until the admin opens this link, because login codes go there. */
    private function showLink(User $user, Telegram $telegram): int
    {
        if (! $telegram->ready()) {
            $this->warn('Set up the Telegram bot in .env, then run this again with --telegram. Admin pages need it.');

            return self::SUCCESS;
        }

        $user->forceFill(['telegram_code' => Str::random(40), 'telegram_code_expires_at' => now()->addDay()])->save();
        $this->line('Open this link on the admin\'s own phone and press Start. It works once, for one day. Keep it secret:');
        $this->line($telegram->link($user));

        return self::SUCCESS;
    }
}
