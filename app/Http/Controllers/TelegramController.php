<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Renter;
use App\Support\CurrentAccount;
use App\Support\InvoiceMessage;
use App\Support\Telegram;
use App\Support\TelegramFailed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TelegramController extends Controller
{
    public function __construct(private Telegram $telegram) {}

    /** Make a link for the renter to open on their own phone. */
    public function invite(Renter $renter): RedirectResponse
    {
        abort_unless($this->telegram->ready(), 404);
        $renter->forceFill(['telegram_code' => Str::random(40), 'telegram_code_expires_at' => now()->addDays(Telegram::CODE_DAYS)])->saveQuietly();

        return back();
    }

    public function disconnect(Renter $renter): RedirectResponse
    {
        $renter->disconnectTelegram();

        return back()->with('success', __('messages.saved'));
    }

    public function send(Invoice $invoice, CurrentAccount $current): RedirectResponse
    {
        $chat = $invoice->lease->mainRenter->telegram_chat_id;

        if ($invoice->voided_at !== null || ! $chat || ! $this->telegram->ready()) {
            throw ValidationException::withMessages(['telegram' => __('messages.telegram_not_connected')]);
        }

        try {
            $this->telegram->text($chat, InvoiceMessage::text($invoice, $current->account()));
        } catch (TelegramFailed $error) {
            report($error);
            throw ValidationException::withMessages(['telegram' => __('messages.telegram_failed')]);
        }
        $invoice->audit('sent');

        if (! $invoice->isPaid()) {
            $this->sendKhqr($chat, $current);
        }

        return back()->with('success', __('messages.telegram_sent'));
    }

    /** Called by Telegram itself, so there is no login. The secret header proves who it is. */
    public function webhook(Request $request): Response
    {
        $secret = (string) config('services.telegram.webhook_secret');
        abort_unless($secret !== '' && hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);
        $this->telegram->receive($request->json()->all());

        return response()->noContent();
    }

    private function sendKhqr(string $chat, CurrentAccount $current): void
    {
        foreach (Currency::cases() as $currency) {
            $path = $current->account()->khqrPath($currency);
            $picture = $path ? Storage::disk(Document::DISK)->get($path) : null;

            if ($picture === null) {
                continue;
            }

            try {
                $this->telegram->photo($chat, $picture, 'KHQR '.$currency->value);
            } catch (TelegramFailed $error) {
                report($error);
                throw ValidationException::withMessages(['telegram' => __('messages.telegram_photo_failed')]);
            }
        }
    }
}
