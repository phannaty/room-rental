<?php

namespace App\Support;

use App\Models\Lease;
use App\Models\LeaseOccupant;
use App\Models\Renter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The same person was saved twice. Everything moves to the one we keep, then the other is deleted.
 * Money and signed agreements belong to the lease, so they follow by themselves. Old invoices keep the name printed on them.
 */
class RenterMerge
{
    public function __construct(public Renter $keep, public Renter $other) {}

    /** Details both have, but not the same. The owner must choose. An ID is its type and number together. */
    public function conflicts(): array
    {
        $fields = array_filter(['name', 'phone', 'nationality'], fn (string $field) => filled($this->keep->$field)
            && filled($this->other->$field) && trim($this->keep->$field) !== trim($this->other->$field));

        if ($this->bothHaveId() && ($this->differentIdNumbers() || $this->keep->id_type !== $this->other->id_type)) {
            $fields[] = 'id';
        }

        return array_values($fields);
    }

    /** They may really be two people. */
    public function differentIdNumbers(): bool
    {
        $plain = fn (string $number) => mb_strtoupper(preg_replace('/[\s\-.]+/u', '', Digits::latin($number)));

        return $this->bothHaveId() && $plain($this->keep->id_number) !== $plain($this->other->id_number);
    }

    /** Both live in this room now. Merging would change the number of people on the next invoice. */
    public function sharedRoom(): ?string
    {
        $open = fn (Renter $renter) => fn (Builder $stay) => $stay->where('renter_id', $renter->id)->whereNull('moved_out');

        return Lease::whereHas('occupants', $open($this->keep))->whereHas('occupants', $open($this->other))
            ->with('room.building')->first()?->room->title();
    }

    /** "moves" to the kept renter, "stops" for the other phone, or nothing to say. */
    public function telegram(): ?string
    {
        return match (true) {
            $this->other->telegram_chat_id === null, $this->other->telegram_chat_id === $this->keep->telegram_chat_id => null,
            $this->keep->telegram_chat_id === null => 'moves',
            default => 'stops',
        };
    }

    /**
     * @param  array<string, string>  $choices  field => "keep" or "other", for each conflict
     */
    public function run(array $choices, bool $samePerson): Renter
    {
        return DB::transaction(function () use ($choices, $samePerson) {
            // Leases first, like every other page, so two people saving never wait for each other forever.
            $ids = [$this->keep->id, $this->other->id];
            Lease::where(fn (Builder $either) => $either->whereIn('main_renter_id', $ids)
                ->orWhereHas('occupants', fn (Builder $stay) => $stay->whereIn('renter_id', $ids)))
                ->orderBy('id')->lockForUpdate()->get();
            $renters = Renter::whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($renters->count() === 2, 404);
            [$this->keep, $this->other] = [$renters[$ids[0]], $renters[$ids[1]]];

            $this->check($choices, $samePerson);
            $moved = [
                'duplicate' => $this->other->name,
                'rooms' => $this->other->occupancies()->with('lease.room.building')->get()
                    ->map(fn (LeaseOccupant $stay) => $stay->lease->room->title())->unique()->join(', '),
                'files' => $this->other->documents()->count(),
            ];
            $chat = $this->telegram() === 'moves' ? $this->other->telegram_chat_id : null;

            $this->keep->update($this->details($choices));
            Lease::where('main_renter_id', $this->other->id)->update(['main_renter_id' => $this->keep->id]);
            $this->other->occupancies()->update(['renter_id' => $this->keep->id]);
            $this->other->documents()->update(['renter_id' => $this->keep->id]);
            // The database refuses this if anything still points to the duplicate.
            $this->other->delete();
            $this->keep->audit('merged', [], $moved);

            if ($chat !== null) {
                $this->keep->connectTelegram($chat);
            }

            return $this->keep;
        });
    }

    private function check(array $choices, bool $samePerson): void
    {
        if ($room = $this->sharedRoom()) {
            throw ValidationException::withMessages(['with' => __('messages.merge_same_room', ['room' => $room])]);
        }

        $errors = [];
        foreach ($this->conflicts() as $field) {
            if (! in_array($choices[$field] ?? null, ['keep', 'other'], true)) {
                $errors[$field] = __('messages.merge_choose');
            }
        }
        if ($this->differentIdNumbers() && ! $samePerson) {
            $errors['same_person'] = __('messages.merge_check_id');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Empty details are filled in from the duplicate. */
    private function details(array $choices): array
    {
        $conflicts = $this->conflicts();
        $from = fn (string $field, bool $keepHasIt) => in_array($field, $conflicts, true)
            ? ($choices[$field] === 'keep' ? $this->keep : $this->other)
            : ($keepHasIt ? $this->keep : $this->other);
        $details = [];

        foreach (['name', 'phone', 'nationality'] as $field) {
            $details[$field] = $from($field, filled($this->keep->$field))->$field;
        }
        $id = $from('id', filled($this->keep->id_number) || (blank($this->other->id_number) && $this->keep->id_type !== null));

        return [...$details, 'id_type' => $id->id_type, 'id_number' => $id->id_number];
    }

    private function bothHaveId(): bool
    {
        return filled($this->keep->id_number) && filled($this->other->id_number);
    }
}
