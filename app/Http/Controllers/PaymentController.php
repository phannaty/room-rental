<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\DepositType;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Concerns\ReadsMoney;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Advances;
use App\Support\Debts;
use App\Support\Money;
use App\Support\Today;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    use ReadsMoney;

    /** Every unpaid invoice of the business, the oldest due date first. */
    public function debts(): Response
    {
        $invoices = Debts::open();

        return Inertia::render('Debts', [
            'summary' => Debts::summary($invoices),
            'invoices' => $invoices->map(fn (Invoice $invoice) => InvoiceController::summary($invoice)),
        ]);
    }

    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $currency = $this->currency($request);
        $data = $request->validate([
            'method' => ['required', Rule::enum(PaymentMethod::class)->except([PaymentMethod::Advance])],
            'currency' => ['required', Rule::enum(Currency::class)],
            'amount' => $this->moneyRules($request, 'amount', $currency),
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Today::date()],
            'reference' => ['nullable', 'required_if:method,khqr', 'string', 'max:60'],
            // A screenshot can be faked, so staff must look in the bank app itself.
            'checked' => ['exclude_unless:method,khqr', 'accepted'],
            'same_transfer' => ['boolean'],
        ], [
            ...$this->moneyMessages('amount'),
            'reference.required_if' => __('messages.reference_needed'),
            'checked.accepted' => __('messages.check_bank_app'),
        ]);
        $method = PaymentMethod::from($data['method']);
        $amount = Money::toMinor($data['amount'], $currency);
        $reference = $method === PaymentMethod::Khqr ? mb_strtoupper(trim($data['reference'])) : null;

        DB::transaction(function () use ($request, $invoice, $data, $method, $currency, $amount, $reference) {
            // Everything about one lease's money waits for this lock.
            $lease = $invoice->lease->locked();
            $invoice->refresh();

            if ($invoice->voided_at !== null) {
                throw ValidationException::withMessages(['amount' => __('messages.invoice_is_void')]);
            }
            if ($invoice->isPaid()) {
                throw ValidationException::withMessages(['amount' => __('messages.already_paid')]);
            }
            if ($amount > $invoice->remaining()[strtolower($currency->value)]) {
                throw ValidationException::withMessages(['amount' => __('messages.pays_too_much')]);
            }

            $used = Advances::referenceUsedOn($reference);
            if ($used && ! ($data['same_transfer'] ?? false)) {
                throw ValidationException::withMessages(['same_transfer' => __('messages.reference_used', ['code' => $used])]);
            }

            $entry = null;
            if ($method === PaymentMethod::Deposit) {
                if ($amount > ($lease->depositBalance()[$currency->value] ?? 0)) {
                    throw ValidationException::withMessages(['amount' => __('messages.deposit_too_much')]);
                }
                $entry = $lease->deposits()->create([
                    'type' => DepositType::Deducted, 'amount' => $amount, 'currency' => $currency,
                    'happened_on' => $data['paid_on'], 'note' => $invoice->code(), 'created_by' => $request->user()->id,
                ]);
            }

            $invoice->payments()->create([
                'method' => $method,
                'amount' => $amount,
                'currency' => $currency,
                'value' => $invoice->valueOf($amount, $currency),
                'paid_on' => $data['paid_on'],
                'reference' => $reference,
                'deposit_entry_id' => $entry?->id,
                'created_by' => $request->user()->id,
            ]);
        });

        return back()->with('success', __('messages.payment_saved'));
    }

    /** Voiding a payment from the deposit or an advance also puts the money back there. */
    public function void(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        DB::transaction(function () use ($payment, $data) {
            $payment->invoice->lease->locked();
            $payment->refresh();

            if ($payment->voided_at !== null) {
                throw ValidationException::withMessages(['reason' => __('messages.already_voided')]);
            }

            $payment->void($data['reason']);
            $payment->depositEntry?->void($data['reason']);
            $payment->advanceEntry?->void($data['reason']);
        });

        return back()->with('success', __('messages.voided'));
    }
}
