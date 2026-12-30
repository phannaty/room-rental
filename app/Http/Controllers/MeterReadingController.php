<?php

namespace App\Http\Controllers;

use App\Enums\LeaseStatus;
use App\Enums\MeterType;
use App\Models\Building;
use App\Models\Lease;
use App\Models\MeterReading;
use App\Support\Digits;
use App\Support\Meters;
use App\Support\Today;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MeterReadingController extends Controller
{
    /** All rented rooms of a building on one screen. Caretakers use this too. */
    public function index(Building $building): Response
    {
        [$leases, $direct] = $this->rented($building)->partition(fn (Lease $lease) => $lease->room->meterTypes() !== []);

        return Inertia::render('Meters/Index', [
            'building' => ['id' => $building->ulid, 'name' => $building->name],
            'types' => $building->meterTypes(),
            'today' => Today::date(),
            // Rooms with nothing to read, so nobody thinks they are missing.
            'direct' => $direct->pluck('room.number')->values(),
            'rooms' => $leases->map(fn (Lease $lease) => [
                'lease' => $lease->ulid,
                'number' => $lease->room->number,
                'renter' => $lease->mainRenter->name,
                'types' => $lease->room->meterTypes(),
                'last' => collect(MeterType::cases())->mapWithKeys(function (MeterType $type) use ($lease) {
                    $last = $lease->readings->where('voided_at', null)->where('type', $type)->sortBy([['read_on', 'asc'], ['id', 'asc']])->last();

                    return [$type->value => $last?->only(['value', 'read_on'])];
                }),
            ])->values(),
        ]);
    }

    public function store(Request $request, Building $building): RedirectResponse
    {
        $rows = is_array($request->input('readings')) ? $request->input('readings') : [];
        $request->merge(['readings' => array_map(fn ($row) => $this->clean(is_array($row) ? $row : []), $rows)]);
        $data = $request->validate([
            'read_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Today::date()],
            'readings' => ['required', 'array', 'max:500'],
            'readings.*.lease' => ['required', 'string'],
            'readings.*.electricity' => self::valueRules(),
            'readings.*.water' => self::valueRules(),
        ], [], ['readings.*.electricity' => __('messages.reading'), 'readings.*.water' => __('messages.reading')]);

        $saved = DB::transaction(function () use ($building, $data) {
            $leases = $this->rented($building)->keyBy('ulid');
            $saved = 0;

            foreach ($data['readings'] as $i => $row) {
                foreach (MeterType::cases() as $type) {
                    if (! isset($row[$type->value])) {
                        continue;
                    }
                    abort_unless($leases->has($row['lease']), 404);
                    Meters::add($leases[$row['lease']]->locked(), $type, (int) $row[$type->value], $data['read_on'], "readings.$i.{$type->value}");
                    $saved++;
                }
            }

            return $saved;
        });

        if ($saved === 0) {
            throw ValidationException::withMessages(['readings' => __('messages.no_readings')]);
        }

        return back()->with('success', __('messages.readings_saved', ['count' => $saved]));
    }

    /** One reading, with the choice to start a new meter. */
    public function storeOne(Request $request, Lease $lease): RedirectResponse
    {
        $request->merge($this->clean($request->only('value')));
        $data = $request->validate([
            'type' => ['required', Rule::enum(MeterType::class)],
            'value' => ['required', ...self::valueRules()],
            'read_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Today::date()],
            'new_meter' => ['boolean'],
        ]);

        DB::transaction(function () use ($lease, $data) {
            $lease = $lease->locked();
            // An ended lease may still miss its last reading.
            if ($lease->status === LeaseStatus::Draft || ($lease->ended_on && $data['read_on'] > $lease->ended_on)) {
                throw ValidationException::withMessages(['value' => __('messages.reading_not_active')]);
            }
            Meters::add($lease, MeterType::from($data['type']), (int) $data['value'], $data['read_on'], 'value', (bool) ($data['new_meter'] ?? false));
        });

        return back()->with('success', __('messages.saved'));
    }

    public function void(Request $request, MeterReading $reading): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        DB::transaction(function () use ($reading, $data) {
            $lease = $reading->lease->locked();
            $reading->refresh();

            if (! Meters::last($lease, $reading->type)?->is($reading) || Meters::billedUpTo($lease, $reading->type) === $reading->id) {
                throw ValidationException::withMessages(['reason' => __('messages.reading_void_latest')]);
            }

            $reading->void($data['reason']);
        });

        return back()->with('success', __('messages.voided'));
    }

    public static function valueRules(): array
    {
        return ['nullable', 'integer', 'between:0,99999999'];
    }

    /** Khmer digits, spaces and commas are fine. */
    private function clean(array $row): array
    {
        return array_map(fn ($value) => is_scalar($value) ? preg_replace('/[\s,]+/', '', Digits::latin((string) $value)) : null, $row);
    }

    private function rented(Building $building)
    {
        return Lease::where('status', LeaseStatus::Active)
            ->whereHas('room', fn ($room) => $room->where('building_id', $building->id))
            ->with(['room.building.prices', 'room.meterRules', 'mainRenter', 'readings'])->get()
            ->sortBy('room.number', SORT_NATURAL);
    }
}
