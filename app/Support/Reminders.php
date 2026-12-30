<?php

namespace App\Support;

use App\Enums\ReminderKind;
use App\Models\Account;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Throwable;

/** Telegram messages about unpaid invoices, for businesses that turned them on. */
class Reminders
{
    public function __construct(private Telegram $telegram, private CurrentAccount $current) {}

    /** Send today's reminders of every business, and return how many were sent. */
    public function sendAll(): int
    {
        if (! $this->telegram->ready()) {
            return 0;
        }

        $sent = 0;
        foreach (Account::where('status', 'active')->where('reminders', true)->orderBy('id')->lazyById() as $account) {
            $sent += $this->current->run($account, fn () => $this->sendFor($account));
        }

        return $sent;
    }

    private function sendFor(Account $account): int
    {
        $sent = 0;

        foreach (ReminderKind::cases() as $kind) {
            // Only the exact day, so turning this on does not send messages about old debts.
            $due = CarbonImmutable::parse(Today::date())->subDays($kind->days())->toDateString();

            foreach (Invoice::valid()->unpaid()->where('due_on', $due)->orderBy('id')->pluck('id') as $id) {
                try {
                    $sent += (int) $this->send($account, $id, $kind);
                } catch (Throwable $error) {
                    report($error); // One problem must not stop the other renters.
                }
            }
        }

        return $sent;
    }

    private function send(Account $account, int $id, ReminderKind $kind): bool
    {
        // Read it again: it may have been paid while the others were sent.
        $invoice = Invoice::valid()->unpaid()->with('lease.mainRenter')->find($id);
        $chat = $invoice?->lease->mainRenter->telegram_chat_id;

        if (! $chat) {
            return false;
        }

        $reminder = $invoice->reminders()->createOrFirst(['kind' => $kind]);
        if (! $reminder->wasRecentlyCreated) {
            return false;
        }

        $this->telegram->text($chat, InvoiceMessage::reminder($invoice, $account, $kind));
        $reminder->update(['sent_at' => now()]);
        $invoice->audit('reminded');
        $this->telegram->khqr($chat, $account);

        return true;
    }
}
