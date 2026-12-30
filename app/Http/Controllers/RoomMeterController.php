<?php

namespace App\Http\Controllers;

use App\Enums\MeterType;
use App\Enums\RoomStatus;
use App\Models\Building;
use App\Models\Room;
use App\Support\Today;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Rooms that pay EDC or the water company directly, in a building where other rooms pay the landlord. */
class RoomMeterController extends Controller
{
    public function edit(Building $building): Response
    {
        $today = Today::date();
        $rooms = $building->rooms()->where('status', '!=', RoomStatus::Retired)->with(['meterRules', 'activeLease.mainRenter'])->get();

        return Inertia::render('Buildings/DirectRooms', [
            'building' => ['id' => $building->ulid, 'name' => $building->name],
            'types' => $building->meterTypes(),
            'today' => $today,
            'rooms' => $rooms->sortBy('number', SORT_NATURAL)->map(fn (Room $room) => [
                'id' => $room->ulid,
                'number' => $room->number,
                'renter' => $room->activeLease?->mainRenter->name,
                'meters' => collect(MeterType::cases())->mapWithKeys(function (MeterType $type) use ($room, $today) {
                    $last = $room->lastMeterRule($type);

                    return [$type->value => [
                        'direct' => $last !== null && ! $last->is_billed,
                        'later' => $last?->starts_on > $today ? $last->starts_on : null,
                    ]];
                }),
            ])->values(),
        ]);
    }

    /** Only the changes are sent, so two people at work do not undo each other. */
    public function update(Request $request, Building $building): RedirectResponse
    {
        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'changes' => ['required', 'array', 'max:1000'],
            'changes.*.room' => ['required', 'string'],
            'changes.*.type' => ['required', Rule::enum(MeterType::class)],
            'changes.*.direct' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($building, $data) {
            $rooms = $building->rooms()->with('meterRules')->get()->keyBy('ulid');

            foreach ($data['changes'] as $change) {
                abort_unless($rooms->has($change['room']), 404);
                $rooms[$change['room']]->changeMeter(MeterType::from($change['type']), ! $change['direct'], $data['starts_on']);
            }
        });

        return redirect()->route('buildings.show', $building)->with('success', __('messages.saved'));
    }
}
