<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A code on Telegram for people who forgot their password. Limits count by phone number,
 * known or not, so nobody can find out who has a login. Never for admins: Telegram is
 * already their second login step, so it must not replace the first one too.
 */
class PasswordCode
{
    public const MINUTES = 10;

    private const TRIES = 5;

    private const SENDS_PER_HOUR = 5;

    public function __construct(private Telegram $telegram) {}

    /** Returns false when too many codes were asked for. It never tells if the number has a login. */
    public function send(string $phone): bool
    {
        if (! RateLimiter::attempt('password-code-send:'.$phone, self::SENDS_PER_HOUR, fn () => true, 3600)) {
            return false;
        }

        // After the answer has gone out, so a slow answer does not give away a known number.
        defer(fn () => $this->deliver($phone));

        return true;
    }

    /** Runs $work with the user when the code is right. Each code works once and allows a few tries. */
    public function redeem(string $phone, string $code, Closure $work): bool
    {
        // Count first, and outside the transaction, so a wrong try is never rolled back.
        if (RateLimiter::hit($this->tries($phone), self::MINUTES * 60) > self::TRIES) {
            Cache::forget($this->key($phone));

            return false;
        }

        return DB::transaction(function () use ($phone, $code, $work) {
            // The lock lets only one request use the code.
            $user = $this->user($phone, lock: true);
            $hash = Cache::get($this->key($phone));

            if (! $user || ! is_string($hash) || ! hash_equals($hash, $this->hash($phone, $code))) {
                return false;
            }

            Cache::forget($this->key($phone));
            $work($user);

            return true;
        });
    }

    private function deliver(string $phone): void
    {
        $user = $this->telegram->ready() ? $this->user($phone) : null;

        if (! $user) {
            return;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->telegram->text($user->telegram_chat_id, __('messages.password_code_text', ['code' => $code, 'minutes' => self::MINUTES], $user->language));

        // Saved only after it was sent, so a failure does not cancel an earlier code.
        Cache::put($this->key($phone), $this->hash($phone, $code), now()->addMinutes(self::MINUTES));
        RateLimiter::clear($this->tries($phone));
    }

    private function user(string $phone, bool $lock = false): ?User
    {
        return User::where('phone', $phone)->where('is_admin', false)->whereNotNull('telegram_chat_id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    private function hash(string $phone, string $code): string
    {
        return hash_hmac('sha256', $phone.'|'.$code, config('app.key'));
    }

    private function key(string $phone): string
    {
        return 'password-code:'.$phone;
    }

    private function tries(string $phone): string
    {
        return 'password-code-try:'.$phone;
    }
}
