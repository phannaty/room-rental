<?php

namespace App\Support;

use App\Enums\Currency;
use App\Models\Account;
use App\Models\Document;
use App\Models\Renter;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** One bot serves every business. A renter joins by opening a one-time link. */
class Telegram
{
    public const CODE_DAYS = 7;

    public function ready(): bool
    {
        return filled(config('services.telegram.token')) && filled(config('services.telegram.username'));
    }

    /** An admin's Telegram is linked only by the user:admin command. */
    public function canConnect(User $user): bool
    {
        return $this->ready() && ! $user->is_admin;
    }

    public function link(Renter|User $person): ?string
    {
        return $this->ready() && $person->telegram_code && $person->telegram_code_expires_at?->isFuture()
            ? 'https://t.me/'.config('services.telegram.username').'?start='.$person->telegram_code
            : null;
    }

    public function text(string $chat, string $text): void
    {
        $this->call('sendMessage', ['chat_id' => $chat, 'text' => $text]);
    }

    public function photo(string $chat, string $contents, string $caption): void
    {
        $this->call('sendPhoto', ['chat_id' => $chat, 'caption' => $caption], $contents);
    }

    /** The landlord's KHQR pictures, so the renter can pay at once. */
    public function khqr(string $chat, Account $account): void
    {
        foreach (Currency::cases() as $currency) {
            $path = $account->khqrPath($currency);
            $picture = $path ? Storage::disk(Document::DISK)->get($path) : null;

            if ($picture !== null) {
                $this->photo($chat, $picture, 'KHQR '.$currency->value);
            }
        }
    }

    public function call(string $method, array $data = [], ?string $photo = null, int $timeout = 10): mixed
    {
        try {
            $request = Http::timeout($timeout)->connectTimeout(5);
            if ($photo !== null) {
                $request = $request->attach('photo', $photo, 'khqr.jpg');
            }
            $response = $request->post('https://api.telegram.org/bot'.config('services.telegram.token').'/'.$method, $data);
        } catch (ConnectionException) {
            throw new TelegramFailed('Telegram did not answer.');
        }

        if ($response->json('ok') !== true) {
            throw new TelegramFailed('Telegram refused '.$method.': '.$response->json('description', 'error '.$response->status()));
        }

        return $response->json('result');
    }

    /** Handle one message to the bot. Used by the webhook and by telegram:poll. */
    public function receive(array $update): void
    {
        $message = $update['message'] ?? null;
        $chat = $message['chat']['id'] ?? null;
        $text = $message['text'] ?? null;

        // Never join a group: other people would read the invoices.
        if (! is_scalar($chat) || ! is_string($text) || ($message['chat']['type'] ?? null) !== 'private') {
            return;
        }

        $answer = match (true) {
            preg_match('/^\/start ([A-Za-z0-9]{40})$/', $text, $found) === 1 => $this->join($found[1], (string) $chat),
            $text === '/stop' => $this->leave((string) $chat),
            default => self::both('telegram_hello'),
        };

        try {
            $this->text((string) $chat, $answer);
        } catch (TelegramFailed $error) {
            report($error);
        }
    }

    /** The bot does not know the business yet, so these two look across all accounts. The code is random and used once. */
    private function join(string $code, string $chat): string
    {
        return DB::transaction(function () use ($code, $chat) {
            $renter = Renter::withoutGlobalScope('account')->where('telegram_code', $code)
                ->where('telegram_code_expires_at', '>', now())->lockForUpdate()->first();

            if (! $renter) {
                return $this->joinUser($code, $chat) ?? self::both('telegram_bad_link');
            }

            $account = $renter->account;
            app(CurrentAccount::class)->run($account, fn () => $renter->connectTelegram($chat));

            return __('messages.telegram_joined', ['name' => $renter->name, 'business' => $account->name], $account->language);
        });
    }

    /** Links come from the profile page, or for an admin only from the user:admin command. /stop does not remove them. */
    private function joinUser(string $code, string $chat): ?string
    {
        $user = User::where('telegram_code', $code)
            ->where('telegram_code_expires_at', '>', now())->lockForUpdate()->first();
        $user?->connectTelegram($chat);

        return $user ? __($user->is_admin ? 'messages.admin_telegram_joined' : 'messages.user_telegram_joined', ['name' => $user->name], $user->language) : null;
    }

    private function leave(string $chat): string
    {
        $renters = Renter::withoutGlobalScope('account')->with('account')->where('telegram_chat_id', $chat)->get();

        foreach ($renters as $renter) {
            app(CurrentAccount::class)->run($renter->account, fn () => $renter->disconnectTelegram());
        }

        return self::both('telegram_left');
    }

    private static function both(string $key): string
    {
        return __("messages.$key", [], 'km')."\n\n".__("messages.$key", [], 'en');
    }
}
