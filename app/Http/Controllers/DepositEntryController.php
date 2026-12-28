<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\DepositType;
use App\Enums\LeaseStatus;
use App\Http\Controllers\Concerns\ReadsMoney;
use App\Models\DepositEntry;
use App\Models\Lease;
use App\Support\Money;
use App\Support\Today;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DepositEntryController extends Controller
{
    use ReadsMoney;

    public function store(Request $request, Lease $lease): RedirectResponse
    {
        $currency = $this->currency($request);
        $data = $request->validate([
            'type' => ['required', Rule::enum(DepositType::class)],
            'currency' => ['required', Rule::enum(Currency::class)],
            'amount' => $this->moneyRules($request, 'amount', $currency),
            'happened_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Today::date()],
            // A deduction must say what it was for.
            'note' => ['nullable', 'required_if:type,deducted', 'string', 'max:255'],
        ], [...$this->moneyMessages('amount'), 'note.required_if' => __('messages.deduction_note')]);
        $type = DepositType::from($data['type']);
        $amount = Money::toMinor($data['amount'], $currency);

        DB::transaction(function () use ($request, $lease, $data, $type, $currency, $amount) {
            // Locked, so two people cannot both refund the same money.
            $lease = $lease->locked();

            if ($type === DepositType::Received && $lease->status === LeaseStatus::Ended) {
                throw ValidationException::withMessages(['type' => __('messages.lease_ended')]);
            }
            if ($type !== DepositType::Received && $amount > ($lease->depositBalance()[$currency->value] ?? 0)) {
                throw ValidationException::withMessages(['amount' => __('messages.deposit_too_much')]);
            }

            $lease->deposits()->create([
                'type' => $type,
                'currency' => $currency,
                'amount' => $amount,
                'happened_on' => $data['happened_on'],
                'note' => $data['note'] ?? null,
                'created_by' => $request->user()->id,
            ]);
        });

        return back()->with('success', __('messages.saved'));
    }

    public function void(Request $request, DepositEntry $deposit): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        DB::transaction(function () use ($deposit, $data) {
            $lease = $deposit->lease->locked();
            $deposit->refresh();

            if ($deposit->voided_at !== null) {
                throw ValidationException::withMessages(['reason' => __('messages.already_voided')]);
            }

            if ($deposit->payment()->exists()) {
                throw ValidationException::withMessages(['reason' => __('messages.deposit_paid_invoice')]);
            }

            $left = ($lease->depositBalance()[$deposit->currency->value] ?? 0) - $deposit->type->sign() * $deposit->amount;
            if ($left < 0) {
                throw ValidationException::withMessages(['reason' => __('messages.deposit_already_used')]);
            }

            $deposit->void($data['reason']);
        });

        return back()->with('success', __('messages.voided'));
    }
}
