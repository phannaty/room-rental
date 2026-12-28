<?php

namespace App\Http\Controllers;

use App\Enums\LeaseStatus;
use App\Http\Controllers\Concerns\PicksRenter;
use App\Models\Lease;
use App\Models\LeaseOccupant;
use App\Support\Today;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaseOccupantController extends Controller
{
    use PicksRenter;

    public function store(Request $request, Lease $lease): RedirectResponse
    {
        DB::transaction(function () use ($request, $lease) {
            $lease = $lease->locked();
            $this->mustBeOpen($lease, 'renter');

            $data = $request->validate([
                ...$this->renterRules($request),
                'moved_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$lease->starts_on],
            ], $this->renterMessages());
            $renter = $this->pickRenter($data);

            if ($lease->occupants()->where('renter_id', $renter->id)->whereNull('moved_out')->exists()) {
                throw ValidationException::withMessages(['renter' => __('messages.already_occupant')]);
            }

            $lease->occupants()->create(['renter_id' => $renter->id, 'moved_in' => $data['moved_in']]);
        });

        return back()->with('success', __('messages.saved'));
    }

    /** Set the date they were reported to the local authority. */
    public function report(Request $request, LeaseOccupant $occupant): RedirectResponse
    {
        $occupant->update($request->validate([
            'reported_on' => ['present', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.Today::date()],
        ]));

        return back()->with('success', __('messages.saved'));
    }

    /** Move someone out. On a draft they never moved in, so the row is removed. */
    public function leave(Request $request, LeaseOccupant $occupant): RedirectResponse
    {
        DB::transaction(function () use ($request, $occupant) {
            $lease = $occupant->lease->locked();
            $occupant->refresh();
            $this->mustBeOpen($lease, 'moved_out');

            if ($occupant->renter_id === $lease->main_renter_id) {
                throw ValidationException::withMessages(['moved_out' => __('messages.main_renter_stays')]);
            }

            if ($lease->status === LeaseStatus::Draft) {
                $occupant->delete();

                return;
            }

            $occupant->update($request->validate([
                'moved_out' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$occupant->moved_in, 'before_or_equal:'.Today::date()],
            ]));
        });

        return back()->with('success', __('messages.saved'));
    }

    private function mustBeOpen(Lease $lease, string $field): void
    {
        if ($lease->status === LeaseStatus::Ended) {
            throw ValidationException::withMessages([$field => __('messages.lease_ended')]);
        }
    }
}
