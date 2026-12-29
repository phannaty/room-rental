<?php

namespace App\Support;

use App\Enums\MeterType;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\MeterReading;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class Meters
{
    /** Load what usage() needs for a list of leases, so it does not ask the database for each one. */
    public static function load(Collection $leases): void
    {
        $types = array_column(MeterType::cases(), 'value');
        $lines = fn () => Invoice::valid()->whereIn('invoices.lease_id', $leases->modelKeys())
            ->join('invoice_lines', 'invoice_lines.invoice_id', '=', 'invoices.id')->whereIn('invoice_lines.type', $types);
        $newest = $lines()->groupBy('invoices.lease_id', 'invoice_lines.type')
            ->selectRaw('invoices.lease_id, invoice_lines.type, max(invoices.period_from) as period_from');
        $billed = $lines()->joinSub($newest, 'newest', fn ($join) => $join
            ->on('newest.lease_id', '=', 'invoices.lease_id')
            ->on('newest.type', '=', 'invoice_lines.type')
            ->on('newest.period_from', '=', 'invoices.period_from'))
            ->get(['invoices.lease_id', 'invoice_lines.type', 'invoice_lines.meter_reading_id', 'invoices.period_to'])->groupBy('lease_id');

        $leases->load('readings')->each(fn (Lease $lease) => $lease->setRelation('lastMeterLines', $billed->get($lease->id, new Collection)));
    }

    /** Valid readings of one meter, oldest first. */
    public static function readings(Lease $lease, MeterType $type): Collection
    {
        if ($lease->relationLoaded('readings')) {
            return $lease->readings->filter(fn (MeterReading $reading) => $reading->voided_at === null && $reading->type === $type)
                ->sortBy([['read_on', 'asc'], ['id', 'asc']])->values();
        }

        return $lease->readings()->valid()->where('type', $type)->orderBy('read_on')->orderBy('id')->get();
    }

    public static function last(Lease $lease, MeterType $type): ?MeterReading
    {
        return self::readings($lease, $type)->last();
    }

    /** Hold the lease with $lease->locked() before calling this. The first reading is always a start reading. */
    public static function add(Lease $lease, MeterType $type, int $value, string $date, string $field, bool $newMeter = false): MeterReading
    {
        $last = self::last($lease, $type);

        if ($last && $date < $last->read_on) {
            throw ValidationException::withMessages([$field => __('messages.reading_too_early', ['date' => $last->read_on])]);
        }
        if ($last && ! $newMeter && $value < $last->value) {
            throw ValidationException::withMessages([$field => __('messages.reading_too_low', ['value' => $last->value])]);
        }

        return $lease->readings()->create([
            'type' => $type, 'value' => $value, 'read_on' => $date,
            'is_start' => ! $last || $newMeter, 'created_by' => auth()->id(),
        ]);
    }

    /** The reading where the last valid invoice stopped, or null when nothing is billed yet. */
    public static function billedUpTo(Lease $lease, MeterType $type): ?int
    {
        return self::lastBilled($lease, $type)?->meter_reading_id;
    }

    /**
     * Units used since the last invoice, up to the first reading taken on or after $since.
     * Null when that reading does not exist yet.
     */
    public static function usage(Lease $lease, MeterType $type, string $since): ?array
    {
        $readings = self::readings($lease, $type);
        $billed = self::lastBilled($lease, $type);
        $until = $lease->billedUntil();
        $from = $billed ? $readings->search(fn (MeterReading $r) => $r->id === $billed->meter_reading_id) : 0;

        if ($from === false || $readings->isEmpty()) {
            return null;
        }

        // The last invoice did not bill this meter: do not bill now what was used in those months.
        if ($until !== null && $billed?->period_to !== $until) {
            $from = self::afterUnbilledMonths($readings, $billed ? $from : null, $until);
        }
        if ($from === null) {
            return null;
        }

        $used = 0;
        $previous = $readings[$from];

        foreach ($readings->slice($from + 1) as $reading) {
            // A new meter starts from its own number, so nothing is counted across the change.
            if (! $reading->is_start) {
                $used += $reading->value - $previous->value;

                if ($reading->read_on >= $since) {
                    return ['units' => $used, 'from' => $readings[$from]->value, 'to' => $reading];
                }
            }
            $previous = $reading;
        }

        // A late reading was already billed with an earlier month, and it covers this one too.
        if ($billed && $readings[$from]->id === $billed->meter_reading_id && $readings[$from]->read_on >= $since) {
            return ['units' => 0, 'from' => $readings[$from]->value, 'to' => $readings[$from]];
        }

        return null;
    }

    /** Where counting starts again: the last reading in those months, or else the first one after them. */
    private static function afterUnbilledMonths(Collection $readings, ?int $billed, string $until): ?int
    {
        $last = $readings->keys()->last(fn (int $i) => $readings[$i]->read_on <= $until);

        return match (true) {
            $billed === null => $last ?? 0,
            $readings[$billed]->read_on > $until => $billed,
            $last > $billed => $last,
            default => $readings->has($billed + 1) ? $billed + 1 : null,
        };
    }

    /** The last valid invoice line of this meter, with the end of its month. */
    private static function lastBilled(Lease $lease, MeterType $type): ?Invoice
    {
        if ($lease->relationLoaded('lastMeterLines')) {
            return $lease->getRelation('lastMeterLines')->firstWhere('type', $type->value);
        }

        return Invoice::valid()->where('invoices.lease_id', $lease->id)
            ->join('invoice_lines', 'invoice_lines.invoice_id', '=', 'invoices.id')
            ->where('invoice_lines.type', $type->value)
            ->orderByDesc('invoices.period_from')->first(['invoice_lines.meter_reading_id', 'invoices.period_to']);
    }
}
