<?php

namespace App\Http\Controllers;

use App\Enums\ChargeBasis;
use App\Enums\Currency;
use App\Enums\LeaseStatus;
use App\Http\Controllers\Concerns\ReadsMoney;
use App\Models\Lease;
use App\Models\LeaseCharge;
use App\Support\Money;
use App\Support\Today;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeaseChargeController extends Controller
{
    use ReadsMoney;

    public function store(Request $request, Lease $lease): RedirectResponse
    {
        DB::transaction(function () use ($request, $lease) {
            $lease = $lease->locked();

            if ($lease->status === LeaseStatus::Ended) {
                throw ValidationException::withMessages(['name' => __('messages.lease_ended')]);
            }

            $currency = $this->currency($request);
            $data = $request->validate([
                'name' => ['required', 'string', 'max:60'],
                'currency' => ['required', Rule::enum(Currency::class)],
                'amount' => $this->moneyRules($request, 'amount', $currency),
                'basis' => ['required', Rule::enum(ChargeBasis::class)],
            ], $this->moneyMessages('amount'));

            $lease->charges()->create([
                ...$data,
                'amount' => Money::toMinor($data['amount'], $currency),
                // Agreed before the first invoice: it counts from the first day.
                'starts_on' => $lease->billedUntil() ? Today::date() : $lease->starts_on,
            ]);
        });

        return back()->with('success', __('messages.saved'));
    }

    /** Stopped charges stay in the history. Only a draft's charge is removed. */
    public function stop(LeaseCharge $charge): RedirectResponse
    {
        DB::transaction(function () use ($charge) {
            $lease = $charge->lease->locked();
            $charge->refresh();

            if ($lease->status === LeaseStatus::Draft) {
                $charge->delete();
            } elseif ($charge->stopped_on === null) {
                $charge->update(['stopped_on' => Today::date()]);
            }
        });

        return back()->with('success', __('messages.saved'));
    }
}
