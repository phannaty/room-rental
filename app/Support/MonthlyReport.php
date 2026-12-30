<?php

namespace App\Support;

use App\Enums\AdvanceType;
use App\Enums\Currency;
use App\Enums\DepositType;
use App\Enums\ExpenseType;
use App\Enums\LeaseStatus;
use App\Enums\LineType;
use App\Enums\PaymentMethod;
use App\Enums\RoomStatus;
use App\Models\AdvanceEntry;
use App\Models\Building;
use App\Models\DepositEntry;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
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

    /** Read "?month=2026-12&building=…". A strange or future month gives the default month. */
    public static function fromRequest(Request $request, string $default): self
    {
        $month = is_string($request->query('month')) ? $request->query('month') : '';
        $building = is_string($request->query('building')) ? $request->query('building') : '';
        $known = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month) === 1 && $month <= self::thisMonth();

        return new self($known ? $month : $default, $building === '' ? null : Building::visible()->where('ulid', $building)->firstOrFail());
    }

    /** What the month and building buttons on a page need. */
    public function toArray(): array
    {
        return [
            'month' => $this->month,
            'this_month' => self::thisMonth(),
            'building' => $this->building?->ulid ?? '',
            'buildings' => Building::visible()->orderBy('name')->get()->map(fn (Building $building) => ['id' => $building->ulid, 'name' => $building->name]),
        ];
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

    /** Money paid in advance and given back in this month. What was used is in payments(). */
    public function advances(): Collection
    {
        return once(fn () => $this->inBuilding(AdvanceEntry::valid(), 'lease.room')->where('type', '!=', AdvanceType::Used)
            ->whereBetween('happened_on', [$this->from, $this->end])->with(['lease.room.building', 'lease.mainRenter'])
            ->orderBy('happened_on')->orderBy('id')->get());
    }

    /** Paid in this month, the newest first. For one building, expenses of the whole business are left out. */
    public function expenses(bool $voided = false): Collection
    {
        return once(fn () => Expense::with('building', 'creator')->whereBetween('paid_on', [$this->from, $this->end])
            ->when(! $voided, fn ($query) => $query->valid())
            ->when($this->building, fn ($query) => $query->where('building_id', $this->building->id))
            ->orderByDesc('paid_on')->orderByDesc('id')->get());
    }

    /** Totals by type, only for types that were used. */
    public function expenseSummary(): array
    {
        $types = $this->expenses()->groupBy(fn (Expense $expense) => $expense->type->value);

        return [
            'count' => $this->expenses()->count(),
            'parts' => collect(ExpenseType::cases())->filter(fn (ExpenseType $type) => $types->has($type->value))
                ->map(fn (ExpenseType $type) => ['type' => $type->value, ...$this->split($types[$type->value])])->values()->all(),
            ...$this->split($this->expenses()),
            'worth' => $this->worth($this->expenses(), 'exchange_rate'),
        ];
    }

    /** Money kept from deposits: for an unpaid invoice, or for damage. */
    private function kept(): Collection
    {
        return once(function () {
            $entries = $this->inBuilding(DepositEntry::valid(), 'lease.room')->where('type', DepositType::Deducted)
                ->whereBetween('happened_on', [$this->from, $this->end])->with('payment.invoice')->get();

            // Damage has no saved rate, so it uses the newest invoice of that day. Then old months keep their numbers.
            return $entries->each(function (DepositEntry $entry) {
                $rate = $entry->payment?->invoice->exchange_rate
                    ?? Invoice::valid()->where('issued_on', '<=', $entry->happened_on)->orderByDesc('issued_on')->orderByDesc('id')->value('exchange_rate')
                    ?? app(CurrentAccount::class)->account()->exchange_rate;
                $entry->setAttribute('rate', $rate);
                $entry->setAttribute('value', $rate === null ? null : ($entry->currency === Currency::USD ? $entry->amount * $rate : $entry->amount * 100));
            });
        });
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
        $early = $this->advances()->where('type', AdvanceType::Received);
        $refunded = $this->advances()->where('type', AdvanceType::Refunded);
        // Only new money: an advance counts on the day it came in, not again when it pays an invoice.
        $new = $this->payments()->whereIn('method', [PaymentMethod::Cash, PaymentMethod::Khqr])->toBase()->concat($early);
        $rooms = $this->rooms()->countBy('status');
        $received = $this->worth($new, fn (Payment|AdvanceEntry $row) => $row instanceof Payment ? $row->invoice->exchange_rate : $row->exchange_rate);
        $kept = $this->kept()->contains(fn (DepositEntry $entry) => $entry->rate === null) ? null : $this->worth($this->kept(), 'rate');
        $expenses = $this->expenseSummary();
        $back = $this->worth($refunded, 'exchange_rate');

        return [
            'billed' => [
                'count' => $this->invoices()->count(),
                'parts' => array_map(fn (LineType $type) => ['type' => $type->value, ...$this->split($lines->where('type', $type))], LineType::cases()),
                ...$this->split($lines),
                'worth' => ['usd' => $this->invoices()->sum('total_usd'), 'khr' => $this->invoices()->sum('total_khr')],
            ],
            'received' => [
                'count' => $new->count(),
                'cash' => $this->split($new->where('method', PaymentMethod::Cash)),
                'khqr' => $this->split($new->where('method', PaymentMethod::Khqr)),
                ...$this->split($new),
                'worth' => $received,
                'early' => $this->split($early), // part of the amounts above
            ],
            'advance' => $this->split($paid->get(PaymentMethod::Advance->value, collect())),
            'refunded' => [...$this->split($refunded), 'worth' => $back],
            'deposit' => $this->split($paid->get(PaymentMethod::Deposit->value, collect())),
            'kept' => [...$this->split($this->kept()), 'worth' => $kept],
            'expenses' => $expenses,
            // Only money that moved. Empty when there is no exchange rate to add up both currencies.
            'profit' => $kept === null ? null : [
                'usd' => $received['usd'] + $kept['usd'] - $back['usd'] - $expenses['worth']['usd'],
                'khr' => $received['khr'] + $kept['khr'] - $back['khr'] - $expenses['worth']['khr'],
            ],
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

    /** Everything in one currency. "value" is in 1/100 riel, and each row has its own rate. */
    private function worth(Rows $rows, string|callable $rate): array
    {
        return [
            'usd' => (int) $rows->groupBy($rate)->map(fn ($same, $rate) => Money::divide((int) $same->sum('value'), (int) $rate))->sum(),
            'khr' => Money::divide((int) $rows->sum('value'), 100),
        ];
    }

    private function inBuilding(Builder $query, string $room): Builder
    {
        return $query->when($this->building, fn ($query) => $query->whereHas($room, fn ($rooms) => $rooms->where('building_id', $this->building->id)));
    }
}
