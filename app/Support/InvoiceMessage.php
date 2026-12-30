<?php

namespace App\Support;

use App\Enums\Currency;
use App\Enums\LineType;
use App\Enums\ReminderKind;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use Carbon\CarbonImmutable;

/** The invoice as a plain Telegram message, in the language of the business. */
class InvoiceMessage
{
    public static function text(Invoice $invoice, Account $account): string
    {
        $say = fn (string $key, array $values = []) => __("messages.$key", $values, $account->language);
        $date = fn (string $day) => CarbonImmutable::parse($day)->format('d/m/Y');
        $left = $invoice->remaining();

        $lines = $invoice->lines()->orderBy('id')->get()->map(function (InvoiceLine $line) use ($say) {
            $name = $line->type === LineType::Charge ? $line->name : $say('tg_'.$line->type->value);
            $units = $line->meter_to !== null ? " ({$line->meter_from} → {$line->meter_to})" : '';

            return "{$name}{$units}: ".Money::display($line->amount, $line->currency);
        });

        return implode("\n", array_filter([
            $account->name,
            $invoice->code().' · '.$invoice->room_title,
            $date($invoice->period_from).' – '.$date($invoice->period_to),
            '',
            ...$lines,
            '',
            $say('tg_total', ['usd' => Money::display($invoice->total_usd, Currency::USD), 'khr' => Money::display($invoice->total_khr, Currency::KHR)]),
            match (true) {
                $invoice->isPaid() => $say('tg_paid'),
                $invoice->paidValue() > 0 => $say('tg_left', ['usd' => Money::display($left['usd'], Currency::USD), 'khr' => Money::display($left['khr'], Currency::KHR)]),
                default => null,
            },
            $invoice->isPaid() ? null : $say('tg_due', ['date' => $date($invoice->due_on)]),
        ], fn ($line) => $line !== null));
    }

    /** Short: the renter already has the invoice. */
    public static function reminder(Invoice $invoice, Account $account, ReminderKind $kind): string
    {
        $say = fn (string $key, array $values = []) => __("messages.$key", $values, $account->language);
        $date = fn (string $day) => CarbonImmutable::parse($day)->format('d/m/Y');
        $left = $invoice->remaining();

        return implode("\n", [
            $account->name,
            $say('tg_remind_'.$kind->value),
            '',
            $invoice->code().' · '.$invoice->room_title,
            $date($invoice->period_from).' – '.$date($invoice->period_to),
            $say('tg_left', ['usd' => Money::display($left['usd'], Currency::USD), 'khr' => Money::display($left['khr'], Currency::KHR)]),
            $say('tg_due', ['date' => $date($invoice->due_on)]),
            '',
            $say('tg_remind_paid'),
        ]);
    }
}
