<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\LeaseStatus;
use App\Enums\RoomStatus;
use App\Models\Building;
use App\Models\Lease;
use App\Models\Room;
use App\Support\CurrentAccount;
use App\Support\Digits;
use App\Support\Money;
use App\Support\RoomLimit;
use App\Support\Today;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    /** Most rooms that can be added in one step. */
    private const MAX_BATCH = 100;

    public function create(Building $building): Response
    {
        return Inertia::render('Rooms/Create', ['building' => ['id' => $building->ulid, 'name' => $building->name]]);
    }

    public function store(Request $request, Building $building): RedirectResponse
    {
        $request->merge([
            'from' => $this->cleanNumber($request->input('from')),
            'to' => $this->cleanNumber($request->input('to')),
        ]);
        $data = $this->validated($request, [
            'from' => ['required', 'string', 'max:20'],
            'to' => ['nullable', 'string', 'max:20'],
        ]);
        $numbers = $this->numbers($data['from'], $data['to'] ?? null);

        DB::transaction(function () use ($building, $data, $numbers) {
            RoomLimit::reserve(count($numbers), 'from');

            $taken = $building->rooms()->whereIn('number', $numbers)->pluck('number');
            if ($taken->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'from' => __('messages.rooms_exist', ['numbers' => $taken->sort(SORT_NATURAL)->take(10)->implode(', ')]),
                ]);
            }

            foreach ($numbers as $number) {
                $room = new Room([...$this->attributes($data), 'number' => $number]);
                $room->building()->associate($building)->save();
            }
        });

        return redirect()->route('buildings.show', $building)
            ->with('success', __('messages.rooms_added', ['count' => count($numbers)]));
    }

    public function show(Room $room, CurrentAccount $current): Response
    {
        $canManage = $current->membership()->canManageProperty();
        $today = Today::date();
        $leases = $room->leases()->visible()->with('mainRenter')->latest('starts_on')->latest('id')->get();

        return Inertia::render('Rooms/Show', [
            'building' => ['id' => $room->building->ulid, 'name' => $room->building->name],
            'room' => [
                'id' => $room->ulid,
                'number' => $room->number,
                'floor' => $room->floor,
                'rent' => $room->default_rent,
                'currency' => $room->currency,
                'status' => $room->status,
                // Only when it differs from the building.
                'direct' => array_keys(array_diff_key($room->building->meterPrices($today), $room->meterPrices($today))),
                'occupied' => $leases->contains('status', LeaseStatus::Active),
            ],
            'leases' => $leases->map(fn (Lease $lease) => [
                'id' => $lease->ulid,
                'renter' => $lease->mainRenter->name,
                ...$lease->only(['status', 'starts_on', 'ends_on', 'ended_on']),
            ]),
            'can_lease' => $canManage && $room->status !== RoomStatus::Retired,
        ]);
    }

    public function edit(Room $room): Response
    {
        return Inertia::render('Rooms/Edit', [
            'building' => ['id' => $room->building->ulid, 'name' => $room->building->name],
            'room' => [
                'id' => $room->ulid,
                'number' => $room->number,
                'floor' => $room->floor,
                'rent' => Money::toInput($room->default_rent, $room->currency),
                'currency' => $room->currency,
                'status' => $room->status,
            ],
        ]);
    }

    public function update(Request $request, Room $room): RedirectResponse
    {
        $request->merge(['number' => $this->cleanNumber($request->input('number'))]);
        $data = $this->validated($request, [
            'number' => ['required', 'string', 'max:20',
                Rule::unique('rooms')->where('building_id', $room->building_id)->ignore($room->id)],
            'status' => ['required', Rule::enum(RoomStatus::class)],
        ]);

        DB::transaction(function () use ($room, $data) {
            // Locked, so a lease cannot start while the room is being retired.
            Room::whereKey($room->id)->lockForUpdate()->firstOrFail();
            if ($data['status'] === RoomStatus::Retired->value && $room->activeLease()->exists()) {
                throw ValidationException::withMessages(['status' => __('messages.room_has_renter')]);
            }

            // Bringing a retired room back uses up a place in the plan again.
            if ($room->status === RoomStatus::Retired && $data['status'] !== RoomStatus::Retired->value) {
                RoomLimit::reserve(1, 'status');
            }

            $room->update([...$this->attributes($data), 'number' => $data['number'], 'status' => $data['status']]);
        });

        return redirect()->route('rooms.show', $room)->with('success', __('messages.saved'));
    }

    private function validated(Request $request, array $rules): array
    {
        $request->merge(['rent' => Money::clean($request->input('rent'))]);
        $currency = is_string($request->input('currency')) ? Currency::tryFrom($request->input('currency')) : null;

        return $request->validate([
            ...$rules,
            'floor' => ['nullable', 'integer', 'between:-5,100'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'rent' => ['required', 'regex:'.Money::pattern($currency)],
        ], ['rent.regex' => __('messages.rent_invalid')]);
    }

    private function attributes(array $data): array
    {
        $currency = Currency::from($data['currency']);

        return [
            'floor' => $data['floor'] ?? null,
            'currency' => $currency,
            'default_rent' => Money::toMinor($data['rent'], $currency),
        ];
    }

    private function cleanNumber(mixed $value): ?string
    {
        return is_scalar($value) ? mb_strtoupper(trim(Digits::latin((string) $value))) : null;
    }

    /** "101" to "110" gives ten rooms; "A01" to "A05" gives five. */
    private function numbers(string $from, ?string $to): array
    {
        if ($to === null || $to === '' || $to === $from) {
            return [$from];
        }

        $pattern = '/^(.*?)(\d{1,6})$/u';
        $valid = preg_match($pattern, $from, $start) && preg_match($pattern, $to, $end)
            && $start[1] === $end[1] && (int) $end[2] >= (int) $start[2];

        if (! $valid) {
            throw ValidationException::withMessages(['to' => __('messages.range_invalid')]);
        }

        if ((int) $end[2] - (int) $start[2] >= self::MAX_BATCH) {
            throw ValidationException::withMessages(['to' => __('messages.range_too_big', ['max' => self::MAX_BATCH])]);
        }

        return array_map(
            fn (int $n) => $start[1].str_pad((string) $n, strlen($start[2]), '0', STR_PAD_LEFT),
            range((int) $start[2], (int) $end[2]),
        );
    }
}
