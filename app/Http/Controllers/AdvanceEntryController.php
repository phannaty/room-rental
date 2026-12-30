<?php

namespace App\Http\Controllers;

use App\Enums\AdvanceType;
use App\Enums\Currency;
use App\Enums\LeaseStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Concerns\ReadsMoney;
use App\Models\AdvanceEntry;
use App\Models\Lease;
use App\Support\Advances;
use App\Support\CurrentAccount;
use App\Support\Money;
use App\Support\Today;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Money a renter pays before the invoice exists, and what is given back. */
class AdvanceEntryController extends Controller
{
    use ReadsMoney;

    public function store(Request $request, Lease $lease, CurrentAccount $current): RedirectResponse
    {
        $currency = $this->currency($request);
        $data = $request->validate([
            // "used" is only made by App\Support\Advances.
            'type' => ['required', Rule::enum(AdvanceType::class)->except([AdvanceType::Used])],
            'method' => ['exclude_unless:type,received', 'required', Rule::enum(PaymentMethod::class)->only([PaymentMethod::Cash, PaymentMethod::Khqr])],
            'currency' => ['required', Rule::enum(Currency::class)],
            'amount' => $this->moneyRules($request, 'amount', $currency),
            'happened_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.Today::date()],
            'reference' => ['exclude_unless:type,received', 'nullable', 'required_if:method,khqr', 'string', 'max:60'],
            'checked' => ['exclude_unless:type,received', 'exclude_unless:method,khqr', 'accepted'],
            'same_transfer' => ['boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            ...$this->moneyMessages('amount'),
            'reference.required_if' => __('messages.reference_needed'),
            'checked.accepted' => __('messages.check_bank_app'),
        ]);
        $type = AdvanceType::from($data['type']);
        $method = isset($data['method']) ? PaymentMethod::from($data['method']) : null;
        $amount = Money::toMinor($data['amount'], $currency);
        $reference = $method === PaymentMethod::Khqr ? mb_strtoupper(trim($data['reference'])) : null;
        $rate = $current->account()->exchange_rate;

        if ($rate === null) {
            throw ValidationException::withMessages(['amount' => __('messages.expense_rate')]);
        }

        DB::transaction(function () use ($request, $lease, $data, $type, $method, $currency, $amount, $reference, $rate) {
            // Everything about one lease's money waits for this lock.
            $lease = $lease->locked();

            if ($type === AdvanceType::Received && $lease->status === LeaseStatus::Ended) {
                throw ValidationException::withMessages(['type' => __('messages.lease_ended')]);
            }
            if ($type === AdvanceType::Refunded && $amount > ($lease->advanceBalance()[$currency->value] ?? 0)) {
                throw ValidationException::withMessages(['amount' => __('messages.advance_too_much')]);
            }
            if (! ($data['same_transfer'] ?? false) && $used = Advances::referenceUsedOn($reference)) {
                throw ValidationException::withMessages(['same_transfer' => __('messages.reference_used', ['code' => $used])]);
            }

            $lease->advances()->create([
                'type' => $type,
                'method' => $method,
                'amount' => $amount,
                'currency' => $currency,
                'exchange_rate' => $rate,
                'value' => $currency === Currency::USD ? $amount * $rate : $amount * 100,
                'happened_on' => $data['happened_on'],
                'reference' => $reference,
                'note' => $data['note'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            if ($type === AdvanceType::Received) {
                Advances::pay($lease);
            }
        });

        return back()->with('success', __('messages.saved'));
    }

    public function void(Request $request, AdvanceEntry $advance): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        DB::transaction(function () use ($advance, $data) {
            $lease = $advance->lease->locked();
            $advance->refresh();

            if ($advance->voided_at !== null) {
                throw ValidationException::withMessages(['reason' => __('messages.already_voided')]);
            }
            if ($advance->type === AdvanceType::Used) {
                throw ValidationException::withMessages(['reason' => __('messages.deposit_paid_invoice')]);
            }

            $left = ($lease->advanceBalance()[$advance->currency->value] ?? 0) - $advance->type->sign() * $advance->amount;
            if ($left < 0) {
                throw ValidationException::withMessages(['reason' => __('messages.advance_already_used')]);
            }

            $advance->void($data['reason']);
        });

        return back()->with('success', __('messages.voided'));
    }
}
