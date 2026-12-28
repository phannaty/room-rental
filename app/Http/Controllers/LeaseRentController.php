<?php

namespace App\Http\Controllers;

use App\Enums\LeaseStatus;
use App\Http\Controllers\Concerns\ReadsMoney;
use App\Models\Lease;
use App\Models\LeaseRent;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaseRentController extends Controller
{
    use ReadsMoney;

    public function store(Request $request, Lease $lease): RedirectResponse
    {
        DB::transaction(function () use ($request, $lease) {
            $lease = $lease->locked();

            if ($lease->status !== LeaseStatus::Active) {
                throw ValidationException::withMessages(['amount' => __('messages.lease_not_active')]);
            }

            $last = $lease->rents()->valid()->orderByDesc('starts_on')->firstOrFail();
            $data = $request->validate([
                'amount' => $this->moneyRules($request, 'amount', $lease->currency),
                'starts_on' => ['required', 'date_format:Y-m-d', 'after:'.$last->starts_on],
            ], $this->moneyMessages('amount'));
            if ($data['starts_on'] <= $lease->billedUntil()) {
                throw ValidationException::withMessages(['starts_on' => __('messages.already_billed')]);
            }
            $amount = Money::toMinor($data['amount'], $lease->currency);

            // The law on special leases does not let the rent go up, not even with the owner's approval.
            $locked = $lease->is_special && $lease->rent_locked_until !== null && $data['starts_on'] <= $lease->rent_locked_until;
            if ($locked && $amount > $last->amount) {
                throw ValidationException::withMessages(['amount' => __('messages.rent_locked', ['date' => $lease->rent_locked_until])]);
            }

            $lease->rents()->create([
                'amount' => $amount,
                'starts_on' => $data['starts_on'],
                'created_by' => $request->user()->id,
            ]);
        });

        return back()->with('success', __('messages.saved'));
    }

    public function void(Request $request, LeaseRent $rent): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        DB::transaction(function () use ($rent, $data) {
            $lease = $rent->lease->locked();
            $valid = $lease->rents()->valid()->orderByDesc('starts_on')->get();

            if ($lease->status !== LeaseStatus::Active || $valid->count() < 2 || ! $valid->first()->is($rent)) {
                throw ValidationException::withMessages(['reason' => __('messages.rent_void_latest')]);
            }

            if ($valid->first()->starts_on <= $lease->billedUntil()) {
                throw ValidationException::withMessages(['reason' => __('messages.already_billed')]);
            }

            $rent->refresh()->void($data['reason']);
        });

        return back()->with('success', __('messages.voided'));
    }
}
