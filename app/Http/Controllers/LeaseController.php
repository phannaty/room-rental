<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\LeaseStatus;
use App\Enums\MeterType;
use App\Enums\RoomStatus;
use App\Http\Controllers\Concerns\PicksRenter;
use App\Http\Controllers\Concerns\ReadsMoney;
use App\Models\AdvanceEntry;
use App\Models\DepositEntry;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\LeaseCharge;
use App\Models\LeaseOccupant;
use App\Models\LeaseRent;
use App\Models\MeterReading;
use App\Models\Room;
use App\Support\CurrentAccount;
use App\Support\Digits;
use App\Support\Meters;
use App\Support\Money;
use App\Support\Phone;
use App\Support\Today;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LeaseController extends Controller
{
    use PicksRenter, ReadsMoney;

    /** The activity log names the room and the person. */
    private const FOR_LOG = ['lease.room.building', 'renter'];

    public function create(Room $room): Response
    {
        return Inertia::render('Leases/Form', [
            'room' => ['id' => $room->ulid, 'title' => $room->title()],
            'lease' => null,
            'defaults' => [
                'starts_on' => Today::date(),
                'rent' => Money::toInput($room->default_rent, $room->currency),
                'currency' => $room->currency,
            ],
            'renters' => $this->renterOptions(),
        ]);
    }

    /** Every lease starts as a draft, so it can be checked before the room becomes occupied. */
    public function store(Request $request, Room $room): RedirectResponse
    {
        $data = $request->validate(
            [...$this->renterRules($request), ...$this->termRules($request)],
            [...$this->renterMessages(), ...$this->termMessages()],
        );

        if ($room->status === RoomStatus::Retired) {
            throw ValidationException::withMessages(['lease' => __('messages.room_not_ready')]);
        }

        $lease = DB::transaction(function () use ($room, $data) {
            $renter = $this->pickRenter($data);
            $lease = new Lease($this->terms($data));
            $lease->room()->associate($room);
            $lease->mainRenter()->associate($renter);
            $lease->save();
            $lease->occupants()->create(['renter_id' => $renter->id, 'moved_in' => $lease->starts_on]);

            return $lease;
        });

        return redirect()->route('leases.show', $lease)->with('success', __('messages.saved'));
    }

    public function show(Lease $lease, CurrentAccount $current): Response
    {
        $canManage = $current->membership()->canManageProperty();
        $lease->load(['room.building', 'mainRenter', 'occupants.renter', 'rents', 'charges']);
        $today = Today::date();

        return Inertia::render('Leases/Show', [
            'today' => $today,
            'lease' => [
                'id' => $lease->ulid,
                'room' => ['id' => $lease->room->ulid, 'title' => $lease->room->title()],
                'renter' => $lease->mainRenter->name,
                'rent_now' => $lease->rentOn($today),
                ...$lease->only(['starts_on', 'ends_on', 'ended_on', 'currency', 'status', 'is_special', 'certified_on', 'rent_locked_until', 'vehicles']),
            ],
            'meters' => $lease->room->building->meterTypes(),
            'readings' => $lease->readings()->latest('read_on')->latest('id')->limit(24)->get()->map(fn (MeterReading $reading) => [
                'id' => $reading->ulid,
                ...$reading->only(['type', 'value', 'read_on', 'is_start']),
                'void_reason' => $reading->voided_at ? $reading->void_reason : null,
            ]),
            'invoices' => $canManage ? $lease->invoices()->withPaid()->latest('number')->get()->map(fn (Invoice $invoice) => InvoiceController::summary($invoice)) : [],
            'occupants' => $lease->occupants->sortBy('id')->map(fn (LeaseOccupant $o) => [
                'id' => $o->ulid,
                'renter' => $o->renter->ulid,
                'name' => $o->renter->name,
                'phone' => Phone::display($o->renter->phone),
                'is_main' => $o->renter_id === $lease->main_renter_id,
                ...$o->only(['moved_in', 'moved_out', 'reported_on']),
            ])->values(),
            'rents' => $lease->rents->sortByDesc('starts_on')->map(fn (LeaseRent $rent) => [
                'id' => $rent->ulid,
                'amount' => $rent->amount,
                'starts_on' => $rent->starts_on,
                'void_reason' => $rent->voided_at ? $rent->void_reason : null,
                'can_void' => $lease->status === LeaseStatus::Active && $this->isLatestChange($lease, $rent),
            ])->values(),
            'charges' => $lease->charges->sortBy('id')->map(fn (LeaseCharge $charge) => [
                'id' => $charge->ulid,
                ...$charge->only(['name', 'amount', 'currency', 'basis', 'starts_on', 'stopped_on']),
            ])->values(),
            // Deposits and files are only for owners and managers.
            'deposits' => $canManage ? $lease->deposits()->with('creator')->latest('happened_on')->latest('id')->get()->map(fn (DepositEntry $entry) => [
                'id' => $entry->ulid,
                ...$entry->only(['type', 'amount', 'currency', 'happened_on', 'note']),
                'by' => $entry->creator?->name,
                'void_reason' => $entry->voided_at ? $entry->void_reason : null,
            ]) : [],
            'balance' => $canManage ? (object) $lease->depositBalance() : (object) [],
            'advances' => $canManage ? $lease->advances()->with('creator')->latest('happened_on')->latest('id')->get()->map(fn (AdvanceEntry $entry) => [
                'id' => $entry->ulid,
                ...$entry->only(['type', 'method', 'amount', 'currency', 'happened_on', 'reference', 'note']),
                'by' => $entry->creator?->name,
                'void_reason' => $entry->voided_at ? $entry->void_reason : null,
            ]) : [],
            'advance_balance' => $canManage ? (object) $lease->advanceBalance() : (object) [],
            'has_rate' => $current->account()->exchange_rate !== null,
            'documents' => $canManage ? $lease->documents()->latest('id')->get()->map(fn (Document $d) => DocumentController::toArray($d)) : [],
            'renters' => $canManage && $lease->status !== LeaseStatus::Ended ? $this->renterOptions() : [],
        ]);
    }

    public function edit(Lease $lease): Response
    {
        abort_if($lease->status === LeaseStatus::Ended, 404);

        return Inertia::render('Leases/Form', [
            'room' => ['id' => $lease->room->ulid, 'title' => $lease->room->title()],
            'lease' => [
                'id' => $lease->ulid,
                'renter' => $lease->mainRenter->name,
                'rent' => Money::toInput($lease->rent, $lease->currency),
                ...$lease->only(['starts_on', 'ends_on', 'currency', 'status', 'is_special', 'certified_on', 'rent_locked_until', 'vehicles']),
            ],
            'defaults' => null,
            'renters' => [],
        ]);
    }

    /** A draft can change freely. After it starts, only the dates and the number of vehicles can. */
    public function update(Request $request, Lease $lease): RedirectResponse
    {
        DB::transaction(function () use ($request, $lease) {
            $lease = $lease->locked();

            if ($lease->status === LeaseStatus::Draft) {
                $data = $request->validate($this->termRules($request), $this->termMessages());
                $oldStart = $lease->starts_on;
                $lease->update($this->terms($data));

                // People who were to move in on the first day still do.
                $lease->occupants()->with(self::FOR_LOG)->where('moved_in', $oldStart)->get()->each->update(['moved_in' => $lease->starts_on]);
                $lease->charges()->with('lease.room.building', 'lease.mainRenter')->where('starts_on', $oldStart)->get()->each->update(['starts_on' => $lease->starts_on]);
            } elseif ($lease->status === LeaseStatus::Active) {
                $lease->update($request->validate([
                    'ends_on' => ['present', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.$lease->starts_on],
                    'certified_on' => ['present', 'nullable', 'date_format:Y-m-d'],
                    'vehicles' => ['required', 'integer', 'between:0,50'],
                ]));
            } else {
                $this->refuse('lease_ended');
            }
        });

        return redirect()->route('leases.show', $lease)->with('success', __('messages.saved'));
    }

    /** Move-in day: read the meters and count the vehicles. */
    public function start(Request $request, Lease $lease): RedirectResponse
    {
        try {
            DB::transaction(function () use ($request, $lease) {
                // Everyone who starts a lease on this room waits here for the others.
                $room = Room::whereKey($lease->room_id)->lockForUpdate()->firstOrFail();
                $lease = $lease->locked();

                match (true) {
                    $lease->status !== LeaseStatus::Draft => $this->refuse('lease_not_draft'),
                    $room->status !== RoomStatus::Active => $this->refuse('room_not_ready'),
                    $room->activeLease()->exists() => $this->refuse('room_occupied'),
                    default => null,
                };

                $data = $request->validate([
                    ...$this->readingRules($request, $lease),
                    'vehicles' => ['required', 'integer', 'between:0,50'],
                    // For someone who already lives here, billing can begin later than the lease.
                    'bills_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$lease->starts_on, 'before_or_equal:'.max($lease->starts_on, Today::date())],
                ]);

                $lease->update(['status' => LeaseStatus::Active, 'vehicles' => $data['vehicles'], 'bills_from' => $data['bills_from']]);
                $this->saveReadings($lease, $data, min($data['bills_from'], Today::date()));
                $lease->rents()->create(['amount' => $lease->rent, 'starts_on' => $lease->starts_on, 'created_by' => auth()->id()]);
            });
        } catch (UniqueConstraintViolationException) {
            // The database index is the last guard.
            $this->refuse('room_occupied');
        }

        return back()->with('success', __('messages.lease_started'));
    }

    public function end(Request $request, Lease $lease): RedirectResponse
    {
        DB::transaction(function () use ($request, $lease) {
            $lease = $lease->locked();

            if ($lease->status !== LeaseStatus::Active) {
                $this->refuse('lease_ended');
            }

            // Ending frees the room at once, so the date cannot be in the future.
            $data = $request->validate(['ended_on' => [
                'required', 'date_format:Y-m-d',
                'after_or_equal:'.min($lease->starts_on, Today::date()),
                'before_or_equal:'.Today::date(),
            ]]);
            if ($data['ended_on'] < $lease->billedUntil()) {
                throw ValidationException::withMessages(['ended_on' => __('messages.already_billed')]);
            }

            // The last invoice needs the last meter numbers.
            $this->saveReadings($lease, $request->validate($this->readingRules($request, $lease)), $data['ended_on']);
            $this->close($lease, $data['ended_on']);
        });

        return back()->with('success', __('messages.lease_ended_ok'));
    }

    /** Cancel a draft. If money or files are already attached, it is kept as an ended lease. */
    public function destroy(Lease $lease): RedirectResponse
    {
        $room = $lease->room;

        DB::transaction(function () use ($lease) {
            $lease = $lease->locked();

            if ($lease->status !== LeaseStatus::Draft) {
                $this->refuse('lease_not_draft');
            }

            if ($lease->deposits()->exists() || $lease->advances()->exists() || $lease->documents()->exists()) {
                $this->close($lease, Today::date());

                return;
            }

            $lease->occupants()->with(self::FOR_LOG)->get()->each->delete();
            $lease->charges()->with('lease.room.building', 'lease.mainRenter')->get()->each->delete();
            $lease->delete();
        });

        return redirect()->route('rooms.show', $room)->with('success', __('messages.lease_cancelled'));
    }

    /** A meter that is billed must be read. Another meter may be. */
    private function readingRules(Request $request, Lease $lease): array
    {
        $billed = $lease->room->building->meterTypes();
        $rules = [];

        foreach (MeterType::cases() as $type) {
            $value = $request->input($type->value);
            $request->merge([$type->value => is_scalar($value) ? preg_replace('/[\s,]+/', '', Digits::latin((string) $value)) : null]);
            $rules[$type->value] = [in_array($type->value, $billed, true) ? 'required' : 'nullable', ...array_slice(MeterReadingController::valueRules(), 1)];
        }

        return $rules;
    }

    private function saveReadings(Lease $lease, array $data, string $date): void
    {
        foreach (MeterType::cases() as $type) {
            if (($data[$type->value] ?? '') !== '') {
                Meters::add($lease, $type, (int) $data[$type->value], $date, $type->value);
            }
        }
    }

    private function close(Lease $lease, string $date): void
    {
        $lease->update(['status' => LeaseStatus::Ended, 'ended_on' => $date]);
        $lease->occupants()->with(self::FOR_LOG)->whereNull('moved_out')->get()->each->update(['moved_out' => $date]);
        $lease->charges()->with('lease.room.building', 'lease.mainRenter')->whereNull('stopped_on')->get()->each->update(['stopped_on' => $date]);
    }

    /** Only the newest change can be voided, and never the first rent. */
    private function isLatestChange(Lease $lease, LeaseRent $rent): bool
    {
        $valid = $lease->rents->whereNull('voided_at')->sortBy('starts_on');

        return $valid->count() > 1 && $valid->last()->is($rent);
    }

    private function termRules(Request $request): array
    {
        $rent = $this->moneyRules($request, 'rent', $this->currency($request));

        return [
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'rent' => $rent,
            'is_special' => ['required', 'boolean'],
            'certified_on' => ['nullable', 'date_format:Y-m-d'],
            // Without this date the rent-raise warning could never appear.
            'rent_locked_until' => ['nullable', 'required_if_accepted:is_special', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ];
    }

    private function termMessages(): array
    {
        return [...$this->moneyMessages('rent'), 'rent_locked_until.required_if_accepted' => __('messages.lock_date_needed')];
    }

    private function terms(array $data): array
    {
        $currency = Currency::from($data['currency']);
        $special = (bool) $data['is_special'];

        return [
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'] ?? null,
            'currency' => $currency,
            'rent' => Money::toMinor($data['rent'], $currency),
            'is_special' => $special,
            'certified_on' => $data['certified_on'] ?? null,
            'rent_locked_until' => $special ? $data['rent_locked_until'] : null,
        ];
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['lease' => __("messages.$message")]);
    }
}
