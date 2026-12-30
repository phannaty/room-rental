<?php

namespace App\Support;

use App\Enums\Currency;
use App\Enums\LeaseStatus;
use App\Enums\LineType;
use App\Enums\PaymentMethod;
use App\Enums\RoomStatus;
use App\Models\Building;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Rows;

/**
 * One month of a business, or of one building. An invoice belongs to the month where its period
 * ends, a payment to the day it was paid. It has money in it, so never show it to a caretaker.
 */
class MonthlyReport
{
    public readonly string $from;

    /** The last day of the month, or today when the month is not over. */
    public readonly string $to;

    private readonly string $end;

    public function __construct(public readonly string $month, public readonly ?Building $building = null)
    {
        $first = CarbonImmutable::parse($month.'-01');
        $this->from = $first->toDateString();
        $this->end = $first->endOfMonth()->toDateString();
        $this->to = min($this->end, Today::date());
    }

    public static function thisMonth(): string
    {
        return substr(Today::date(), 0, 7);
    }

    /** The last month that is over. */
    public static function lastMonth(): string
    {
        return CarbonImmutable::parse(self::thisMonth().'-01')->subMonth()->format('Y-m');
    }

    public function isOver(): bool
    {
        return $this->end < Today::date();
    }

    public function invoices(): Collection
    {
        return once(fn () => $this->inBuilding(Invoice::valid(), 'lease.room')
            ->whereBetween('period_to', [$this->from, $this->end])->with('lines')->orderBy('number')->get());
    }

    public function payments(): Collection
    {
        return once(fn () => $this->inBuilding(Payment::valid(), 'invoice.lease.room')
            ->whereBetween('paid_on', [$this->from, $this->end])->with('invoice')->orderBy('paid_on')->orderBy('id')->get());
    }

    /** Invoices made by the last day, with what was still to pay on that day. */
    public function owed(): Collection
    {
        return once(fn () => $this->inBuilding(Invoice::valid(), 'lease.room')
            ->where('issued_on', '<=', $this->to)->unpaid($this->to)->withPaid($this->to)->orderBy('due_on')->orderBy('number')->get());
    }

    /** Each room on the last day: "rented", "repair" or "vacant". Old repairs are not known, so they count as vacant. */
    public function rooms(): Rows
    {
        return once(function () {
            $rented = Lease::whereNotNull('bills_from')->where('starts_on', '<=', $this->to)
                ->where(fn ($either) => $either->where('status', LeaseStatus::Active)->orWhere('ended_on', '>', $this->to))
                ->pluck('room_id')->flip();

            return Room::with('building')->when($this->building, fn ($room) => $room->where('building_id', $this->building->id))->get()
                ->filter(fn (Room $room) => $rented->has($room->id)
                    || ($room->status !== RoomStatus::Retired && $room->created_at->timezone('Asia/Phnom_Penh')->toDateString() <= $this->to))
                ->map(fn (Room $room) => [
                    'id' => $room->ulid,
                    'building' => $room->building->name,
                    'number' => $room->number,
                    'floor' => $room->floor,
                    'rent' => $room->default_rent,
                    'currency' => $room->currency,
                    'status' => match (true) {
                        $rented->has($room->id) => 'rented',
                        ! $this->isOver() && $room->status === RoomStatus::Repair => 'repair',
                        default => 'vacant',
                    },
                ])->sort(fn (array $a, array $b) => strnatcmp($a['building'], $b['building']) ?: strnatcmp($a['number'], $b['number']))->values();
        });
    }

    /** The numbers at the top. "worth" is everything in one currency, at the rate of each invoice. */
    public function summary(): array
    {
        $lines = $this->invoices()->flatMap->lines;
        $paid = $this->payments()->groupBy(fn (Payment $payment) => $payment->method->value);
        $new = $this->payments()->where('method', '!=', PaymentMethod::Deposit);
        $rooms = $this->rooms()->countBy('status');

        return [
            'billed' => [
                'count' => $this->invoices()->count(),
                'parts' => array_map(fn (LineType $type) => ['type' => $type->value, ...$this->split($lines->where('type', $type))], LineType::cases()),
                ...$this->split($lines),
                'worth' => ['usd' => $this->invoices()->sum('total_usd'), 'khr' => $this->invoices()->sum('total_khr')],
            ],
            'received' => [
                'count' => $new->count(),
                'cash' => $this->split($paid->get(PaymentMethod::Cash->value, collect())),
                'khqr' => $this->split($paid->get(PaymentMethod::Khqr->value, collect())),
                ...$this->split($new),
                'worth' => [
                    'usd' => $new->groupBy('invoice.exchange_rate')->map(fn ($same, $rate) => Money::divide((int) $same->sum('value'), (int) $rate))->sum(),
                    'khr' => Money::divide((int) $new->sum('value'), 100),
                ],
            ],
            'deposit' => $this->split($paid->get(PaymentMethod::Deposit->value, collect())),
            'owed' => [
                'count' => $this->owed()->count(),
                'usd' => $this->owed()->sum(fn (Invoice $invoice) => $invoice->remaining()['usd']),
                'khr' => $this->owed()->sum(fn (Invoice $invoice) => $invoice->remaining()['khr']),
            ],
            'rooms' => ['rented' => $rooms->get('rented', 0), 'vacant' => $rooms->get('vacant', 0), 'repair' => $rooms->get('repair', 0)],
        ];
    }

    /** Add up amounts without mixing the two currencies. */
    private function split(Rows $rows): array
    {
        return [
            'usd' => (int) $rows->where('currency', Currency::USD)->sum('amount'),
            'khr' => (int) $rows->where('currency', Currency::KHR)->sum('amount'),
        ];
    }

    private function inBuilding(Builder $query, string $room): Builder
    {
        return $query->when($this->building, fn ($query) => $query->whereHas($room, fn ($rooms) => $rooms->where('building_id', $this->building->id)));
    }
}
