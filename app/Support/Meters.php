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
    /** Valid readings of one meter, oldest first. */
    public static function readings(Lease $lease, MeterType $type): Collection
    {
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
        return Invoice::valid()->where('invoices.lease_id', $lease->id)
            ->join('invoice_lines', 'invoice_lines.invoice_id', '=', 'invoices.id')
            ->where('invoice_lines.type', $type->value)
            ->orderByDesc('invoices.period_from')->value('invoice_lines.meter_reading_id');
    }

    /**
     * Units used since the last invoice, up to the first reading taken on or after $since.
     * Null when that reading does not exist yet.
     */
    public static function usage(Lease $lease, MeterType $type, string $since): ?array
    {
        $readings = self::readings($lease, $type);
        $billed = self::billedUpTo($lease, $type);
        $until = $lease->billedUntil();
        $from = match (true) {
            $billed !== null => $readings->search(fn (MeterReading $r) => $r->id === $billed),
            // The price was added later: do not bill what was used in months already invoiced.
            $until !== null => $readings->keys()->last(fn (int $i) => $readings[$i]->read_on <= $until) ?? 0,
            default => 0,
        };

        if ($from === false || $readings->isEmpty()) {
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

        return null;
    }
}
