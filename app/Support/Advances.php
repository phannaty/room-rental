<?php

namespace App\Support;

use App\Enums\AdvanceType;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Models\AdvanceEntry;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;

/** Uses money paid in advance. Staff already confirmed that money, so the owner allows this to happen by itself. */
class Advances
{
    /** Pay the unpaid invoices of a lease, the oldest first. The caller holds the lock on the lease. */
    public static function pay(Lease $lease): void
    {
        $balance = array_filter($lease->advanceBalance(), fn (int $amount) => $amount > 0);
        if ($balance === []) {
            return;
        }

        foreach ($lease->invoices()->valid()->unpaid()->orderBy('period_from')->get() as $invoice) {
            // Start with the currency of most of the invoice, so dollars pay a rent in dollars.
            $mostlyUsd = $invoice->valueOf($invoice->subtotal_usd, Currency::USD) >= $invoice->valueOf($invoice->subtotal_khr, Currency::KHR);

            foreach ($mostlyUsd ? [Currency::USD, Currency::KHR] : [Currency::KHR, Currency::USD] as $currency) {
                $amount = $invoice->isPaid() ? 0 : min($balance[$currency->value] ?? 0, $invoice->remaining()[strtolower($currency->value)]);

                if ($amount > 0) {
                    self::payOne($lease, $invoice, $amount, $currency);
                    $balance[$currency->value] -= $amount;
                }
            }
        }
    }

    /** Where a bank transaction number was used before: an invoice or an advance. */
    public static function referenceUsedOn(?string $reference): ?string
    {
        if ($reference === null) {
            return null;
        }

        return Payment::valid()->where('reference', $reference)->with('invoice')->first()?->invoice->code()
            ?? AdvanceEntry::valid()->where('reference', $reference)->with('lease')->first()?->lease->title();
    }

    private static function payOne(Lease $lease, Invoice $invoice, int $amount, Currency $currency): void
    {
        $shared = ['amount' => $amount, 'currency' => $currency, 'value' => $invoice->valueOf($amount, $currency), 'created_by' => auth()->id()];

        $payment = $invoice->payments()->create([...$shared, 'method' => PaymentMethod::Advance, 'paid_on' => Today::date()]);
        $lease->advances()->create([
            ...$shared, 'payment_id' => $payment->id, 'type' => AdvanceType::Used, 'exchange_rate' => $invoice->exchange_rate,
            'happened_on' => Today::date(), 'note' => $invoice->code(),
        ]);
    }
}
