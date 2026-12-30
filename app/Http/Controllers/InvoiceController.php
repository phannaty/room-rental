<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Models\AuditLog;
use App\Models\Building;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Lease;
use App\Models\Payment;
use App\Support\CurrentAccount;
use App\Support\InvoiceMaker;
use App\Support\Meters;
use App\Support\Phone;
use App\Support\Telegram;
use App\Support\Today;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function __construct(private InvoiceMaker $maker) {}

    public function index(Building $building, CurrentAccount $current): Response
    {
        $waiting = $this->unbilled($building);
        Meters::load($waiting);
        $invoices = Invoice::whereHas('lease.room', fn ($room) => $room->where('building_id', $building->id))
            ->withPaid()->latest('number')->simplePaginate(30);

        return Inertia::render('Invoices/Index', [
            'building' => ['id' => $building->ulid, 'name' => $building->name],
            'has_rate' => $current->account()->exchange_rate !== null,
            'waiting' => $waiting->map(fn (Lease $lease) => [
                'id' => $lease->ulid,
                'room' => $lease->room->number,
                'renter' => $lease->mainRenter->name,
                'problem' => $this->maker->problem($lease),
                'period' => $this->maker->nextPeriod($lease),
            ])->where('problem', '!=', 'billed')->values(),
            'invoices' => $invoices->getCollection()->map(fn (Invoice $invoice) => self::summary($invoice)),
            'newer' => $invoices->previousPageUrl(),
            'older' => $invoices->nextPageUrl(),
        ]);
    }

    /** Make every invoice in this building that is ready. The others stay on the waiting list. */
    public function store(Building $building): RedirectResponse
    {
        $made = $this->unbilled($building)->sum(fn (Lease $lease) => $this->maker->makeAll($lease));

        if ($made === 0) {
            throw ValidationException::withMessages(['invoices' => __('messages.no_invoices_ready')]);
        }

        return back()->with('success', __('messages.invoices_made', ['count' => $made]));
    }

    public function show(Invoice $invoice, CurrentAccount $current, Telegram $telegram): Response
    {
        return Inertia::render('Invoices/Show', [
            'business' => ['name' => $current->account()->name, 'phone' => Phone::display($current->account()->phone)],
            'invoice' => [
                ...self::summary($invoice),
                ...$invoice->only(['issued_on', 'exchange_rate', 'subtotal_usd', 'subtotal_khr']),
                'lease' => $invoice->lease->ulid,
                'can_void' => $invoice->voided_at === null && $this->isLatest($invoice),
            ],
            'today' => Today::date(),
            'deposit' => (object) $invoice->lease->depositBalance(),
            'payments' => $invoice->payments()->with('creator')->latest('paid_on')->latest('id')->get()->map(fn (Payment $payment) => [
                'id' => $payment->ulid,
                ...$payment->only(['method', 'amount', 'currency', 'paid_on', 'reference']),
                'by' => $payment->creator?->name,
                'void_reason' => $payment->voided_at ? $payment->void_reason : null,
            ]),
            'khqr' => array_values(array_filter(Currency::cases(), fn (Currency $currency) => $current->account()->khqrPath($currency) !== null)),
            'telegram' => [
                'ready' => $telegram->ready(),
                'connected' => $invoice->lease->mainRenter->telegram_chat_id !== null,
                'renter' => $invoice->lease->mainRenter->ulid,
                'reminded_at' => $invoice->reminders()->whereNotNull('sent_at')->latest('sent_at')->first()?->sent_at->toIso8601String(),
                'sent_at' => AuditLog::where('action', 'invoice.sent')->where('record_id', $invoice->id)->latest('id')->first()?->created_at->toIso8601String(),
            ],
            'lines' => $invoice->lines()->orderBy('id')->get()->map(fn (InvoiceLine $line) => [
                'id' => $line->ulid,
                ...$line->only(['type', 'name', 'quantity', 'unit_price', 'days', 'days_in_month', 'meter_from', 'meter_to', 'amount', 'currency']),
            ]),
        ]);
    }

    /** Voiding opens the month again, so a corrected invoice can be made. */
    public function void(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        DB::transaction(function () use ($invoice, $data) {
            $invoice->lease->locked();
            $invoice->refresh();

            $payments = $invoice->payments()->valid()->with('advanceEntry')->get();
            if ($payments->contains(fn (Payment $payment) => $payment->method !== PaymentMethod::Advance)) {
                throw ValidationException::withMessages(['reason' => __('messages.invoice_has_payments')]);
            }
            if ($invoice->voided_at !== null || ! $this->isLatest($invoice)) {
                throw ValidationException::withMessages(['reason' => __('messages.invoice_void_latest')]);
            }

            // Money paid in advance goes back, ready for the corrected invoice.
            foreach ($payments as $payment) {
                $payment->void($data['reason']);
                $payment->advanceEntry->void($data['reason']);
            }
            $invoice->void($data['reason']);
        });

        return back()->with('success', __('messages.voided'));
    }

    public static function summary(Invoice $invoice): array
    {
        return [
            'id' => $invoice->ulid,
            'code' => $invoice->code(),
            'room' => $invoice->room_title,
            'renter' => $invoice->renter_name,
            ...$invoice->only(['period_from', 'period_to', 'due_on', 'total_usd', 'total_khr']),
            'void_reason' => $invoice->voided_at ? $invoice->void_reason : null,
            'left' => $invoice->remaining(),
            'status' => match (true) {
                $invoice->isPaid() => 'paid',
                $invoice->isOverdue() => 'overdue',
                $invoice->paidValue() > 0 => 'part',
                default => 'unpaid',
            },
        ];
    }

    private function isLatest(Invoice $invoice): bool
    {
        return Invoice::valid()->where('lease_id', $invoice->lease_id)->where('period_from', '>', $invoice->period_from)->doesntExist();
    }

    /** Running leases, and ended ones whose last days are not billed yet. */
    private function unbilled(Building $building): Collection
    {
        return Lease::unbilled()
            ->whereHas('room', fn ($room) => $room->where('building_id', $building->id))
            ->with(['room.building.prices', 'room.meterRules', 'mainRenter', 'rents'])
            ->withMax(['invoices as billed_until' => fn ($invoice) => $invoice->valid()], 'period_to')->get()
            ->sortBy('room.number', SORT_NATURAL);
    }
}
