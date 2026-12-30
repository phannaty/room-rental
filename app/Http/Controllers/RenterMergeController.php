<?php

namespace App\Http\Controllers;

use App\Enums\LeaseStatus;
use App\Models\LeaseOccupant;
use App\Models\Renter;
use App\Support\Phone;
use App\Support\RenterMerge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Only for owners, because it cannot be undone. */
class RenterMergeController extends Controller
{
    /** First choose the duplicate, then compare the two. */
    public function show(Request $request, Renter $renter): Response
    {
        $merge = $request->has('with') ? new RenterMerge($renter, $this->other($request, $renter)) : null;

        return Inertia::render('Renters/Merge', [
            'renter' => $this->card($renter),
            'other' => $merge ? $this->card($merge->other) : null,
            'conflicts' => $merge?->conflicts() ?? [],
            'different_ids' => $merge?->differentIdNumbers() ?? false,
            'shared_room' => $merge?->sharedRoom(),
            'telegram' => $merge?->telegram(),
            'renters' => $merge ? [] : Renter::whereKeyNot($renter->id)->orderBy('name')->orderBy('id')->get()->map(fn (Renter $one) => [
                'id' => $one->ulid,
                'name' => $one->name,
                'phone' => Phone::display($one->phone),
                'likely' => ($renter->phone !== null && $one->phone === $renter->phone)
                    || mb_strtolower(trim($one->name)) === mb_strtolower(trim($renter->name)),
            ]),
        ]);
    }

    public function store(Request $request, Renter $renter): RedirectResponse
    {
        $merge = new RenterMerge($renter, $this->other($request, $renter));
        $kept = $merge->run($request->only(['name', 'phone', 'nationality', 'id']), $request->boolean('same_person'));

        return redirect()->route('renters.show', $kept)->with('success', __('messages.renters_merged'));
    }

    private function other(Request $request, Renter $renter): Renter
    {
        $ulid = $request->input('with');
        abort_unless(is_string($ulid), 404);

        return Renter::where('ulid', $ulid)->whereKeyNot($renter->id)->firstOrFail();
    }

    private function card(Renter $renter): array
    {
        $stays = $renter->occupancies()->with('lease.room.building')->get();
        $rooms = fn ($some) => $some->map(fn (LeaseOccupant $stay) => $stay->lease->room->title())->unique()->values();
        [$now, $before] = $stays->partition(fn (LeaseOccupant $stay) => $stay->moved_out === null && $stay->lease->status === LeaseStatus::Active);

        return [
            'id' => $renter->ulid,
            'phone' => Phone::display($renter->phone),
            ...$renter->only(['name', 'nationality', 'id_type', 'id_number']),
            'rooms' => $rooms($now),
            'other_rooms' => $rooms($before),
            'photos' => $renter->documents()->count(),
            'telegram' => $renter->telegram_chat_id !== null,
        ];
    }
}
