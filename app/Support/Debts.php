<?php

namespace App\Support;

use App\Models\Invoice;
use Illuminate\Database\Eloquent\Collection;

/** What renters still owe the current business. */
class Debts
{
    public static function open(): Collection
    {
        return Invoice::valid()->unpaid()->withPaid()->orderBy('due_on')->orderBy('number')->get();
    }

    public static function summary(Collection $invoices): array
    {
        return [
            'count' => $invoices->count(),
            'overdue' => $invoices->filter->isOverdue()->count(),
            'usd' => $invoices->sum(fn (Invoice $invoice) => $invoice->remaining()['usd']),
            'khr' => $invoices->sum(fn (Invoice $invoice) => $invoice->remaining()['khr']),
        ];
    }
}
