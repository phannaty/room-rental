<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The second login step for admins: a code sent to their Telegram. It is checked
 * for each session, so a "remember me" login must pass it again.
 */
class AdminCode
{
    public const SESSION = 'admin_code_passed';

    public const MINUTES = 5;

    private const TRIES = 5;

    private const SENDS_PER_HOUR = 5;

    public function __construct(private Telegram $telegram) {}

    public static function passed(Request $request): bool
    {
        return $request->user()->is_admin && $request->session()->get(self::SESSION) === $request->user()->id;
    }

    public function canSend(User $user): bool
    {
        return $this->telegram->ready() && $user->telegram_chat_id !== null;
    }

    public function waiting(User $user): bool
    {
        return Cache::has($this->key($user));
    }

    /** Returns false when too many codes were asked for. Throws TelegramFailed when it cannot be sent. */
    public function send(User $user): bool
    {
        if (! RateLimiter::attempt('admin-code-send:'.$user->id, self::SENDS_PER_HOUR, fn () => true, 3600)) {
            return false;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->telegram->text($user->telegram_chat_id, __('messages.admin_code_text', ['code' => $code, 'minutes' => self::MINUTES]));

        // Saved only after it was sent, so a failure does not cancel an earlier code.
        Cache::put($this->key($user), Hash::make($code), now()->addMinutes(self::MINUTES));
        RateLimiter::clear($this->tries($user));

        return true;
    }

    /** Each code works once and allows a few tries. */
    public function check(User $user, string $code): bool
    {
        // Count first, so many guesses at the same moment cannot pass the limit.
        if (RateLimiter::hit($this->tries($user), self::MINUTES * 60) > self::TRIES) {
            Cache::forget($this->key($user));

            return false;
        }

        $hash = Cache::get($this->key($user));

        if ($hash === null || ! Hash::check($code, $hash)) {
            return false;
        }

        // Only one request can take the code away, so it cannot be used twice.
        return Cache::pull($this->key($user)) !== null;
    }

    private function key(User $user): string
    {
        return 'admin-code:'.$user->id;
    }

    private function tries(User $user): string
    {
        return 'admin-code-try:'.$user->id;
    }
}
