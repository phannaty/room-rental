<?php

namespace App\Support;

use App\Enums\ChargeBasis;
use App\Enums\Currency;
use App\Enums\LineType;
use App\Enums\MeterType;
use App\Models\Account;
use App\Models\Building;
use App\Models\Invoice;
use App\Models\Lease;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bills a lease for months that are over. A month runs from the building's billing
 * day to the day before the next one. The first and last month are often shorter,
 * and are then charged by the day.
 */
class InvoiceMaker
{
    /** Meters may be read up to this many days before the month ends. */
    public const EARLY_READING_DAYS = 6;

    /** The billing month of a building that a date falls in: its first and last day. */
    public static function month(Building $building, CarbonImmutable $date): array
    {
        // Billing days are 1 to 28, so every month has them.
        $day = $building->billing_day;
        $start = $date->day >= $day ? $date->setDay($day) : $date->subMonthNoOverflow()->setDay($day);

        return [$start, $start->addMonthNoOverflow()->subDay()];
    }

    /** Leases with a month that is over and has no invoice yet. */
    public function waiting(): Collection
    {
        $today = Today::date();

        return Lease::unbilled()->with(['room.building.prices', 'room.meterRules'])
            ->withMax(['invoices as billed_until' => fn ($invoice) => $invoice->valid()], 'period_to')->get()
            ->filter(function (Lease $lease) use ($today) {
                $period = $this->nextPeriod($lease);

                return $period !== null && ($lease->ended_on !== null || $period['to'] < $today);
            });
    }

    /** True when a meter has no reading yet for these days. */
    public function needsReading(Lease $lease, string $from, string $to): bool
    {
        return $this->meterLines($lease, ['from' => $from, 'to' => $to]) === null;
    }

    /** The next month to bill, or null when everything is billed. */
    public function nextPeriod(Lease $lease): ?array
    {
        if ($lease->bills_from === null) {
            return null;
        }

        $last = $lease->billedUntil();
        $from = $last ? CarbonImmutable::parse($last)->addDay() : CarbonImmutable::parse($lease->bills_from);

        [$monthStart, $monthEnd] = self::month($lease->room->building, $from);
        $to = min($monthEnd->toDateString(), $lease->ended_on ?? '9999-12-31');

        if ($from->toDateString() > $to) {
            return null;
        }

        return [
            'from' => $from->toDateString(),
            'to' => $to,
            'days_in_month' => (int) $monthStart->diffInDays($monthEnd) + 1,
        ];
    }

    /** Why the next invoice cannot be made yet: "billed", "not_due", "needs_rate", "needs_reading", or null when it can. */
    public function problem(Lease $lease): ?string
    {
        $period = $this->nextPeriod($lease);

        return match (true) {
            $period === null => 'billed',
            $lease->ended_on === null && $period['to'] >= Today::date() => 'not_due',
            app(CurrentAccount::class)->account()->exchange_rate === null => 'needs_rate',
            $this->meterLines($lease, $period) === null => 'needs_reading',
            default => null,
        };
    }

    /** Make every invoice this lease is ready for, and return how many. */
    public function makeAll(Lease $lease): int
    {
        return DB::transaction(function () use ($lease) {
            $lease = $lease->locked();

            for ($made = 0; $this->problem($lease) === null; $made++) {
                $this->make($lease);
            }
            if ($made > 0) {
                Advances::pay($lease);
            }

            return $made;
        });
    }

    private function make(Lease $lease): Invoice
    {
        $period = $this->nextPeriod($lease);
        $building = $lease->room->building;
        $lines = [...$this->rentLines($lease, $period), ...$this->meterLines($lease, $period), ...$this->chargeLines($lease, $period)];

        $sum = fn (Currency $currency) => collect($lines)->where('currency', $currency)->sum('amount');
        [$usd, $khr] = [$sum(Currency::USD), $sum(Currency::KHR)];

        // The locked account row hands out the invoice numbers one at a time.
        $account = Account::whereKey($lease->account_id)->lockForUpdate()->firstOrFail();
        $rate = $account->exchange_rate;
        $today = Today::date();

        $invoice = $lease->invoices()->create([
            'number' => (int) Invoice::max('number') + 1,
            'renter_name' => $lease->mainRenter->name,
            'room_title' => $lease->room->title(),
            'period_from' => $period['from'],
            'period_to' => $period['to'],
            'issued_on' => $today,
            'due_on' => CarbonImmutable::parse($today)->addDays($building->due_days)->toDateString(),
            'exchange_rate' => $rate,
            'subtotal_usd' => $usd,
            'subtotal_khr' => $khr,
            'total_usd' => $usd + Money::divide($khr * 100, $rate),
            'total_khr' => $khr + Money::divide($usd * $rate, 100 * 100) * 100, // to the nearest 100 riel
            'created_by' => auth()->id(),
        ]);
        foreach ($lines as $line) {
            $invoice->lines()->create($line);
        }

        return $invoice;
    }

    /** One line for each rent that applied in the month. */
    private function rentLines(Lease $lease, array $period): array
    {
        $days = [];
        for ($date = CarbonImmutable::parse($period['from']); $date->toDateString() <= $period['to']; $date = $date->addDay()) {
            $rent = $lease->rentOn($date->toDateString());
            $days[$rent] = ($days[$rent] ?? 0) + 1;
        }

        return array_map(
            fn (int $rent, int $count) => $this->monthly(LineType::Rent, null, 1, $rent, $lease->currency, $count, $period),
            array_keys($days), $days,
        );
    }

    /** A month uses the price of its last day. Null when a meter still has to be read. */
    private function meterLines(Lease $lease, array $period): ?array
    {
        $since = CarbonImmutable::parse($period['to'])->subDays(self::EARLY_READING_DAYS)->toDateString();
        $lines = [];

        foreach ($lease->room->meterPrices($period['to']) as $type => $price) {
            $usage = Meters::usage($lease, MeterType::from($type), max($since, $period['from']));

            if ($usage === null) {
                return null;
            }

            $lines[] = [
                'type' => LineType::from($type),
                'meter_reading_id' => $usage['to']->id,
                'quantity' => $usage['units'],
                'unit_price' => $price['amount'],
                'meter_from' => $usage['from'],
                'meter_to' => $usage['to']->value,
                'amount' => $usage['units'] * $price['amount'],
                'currency' => $price['currency'],
            ];
        }

        return $lines;
    }

    private function chargeLines(Lease $lease, array $period): array
    {
        $people = $lease->occupants()->where('moved_in', '<=', $period['to'])
            ->where(fn ($query) => $query->whereNull('moved_out')->orWhere('moved_out', '>=', $period['to']))->count();
        $lines = [];

        foreach ($lease->charges()->orderBy('id')->get() as $charge) {
            $from = max($charge->starts_on, $period['from']);
            $to = min($charge->stopped_on ?? $period['to'], $period['to']);
            $quantity = match ($charge->basis) {
                ChargeBasis::Room => 1,
                ChargeBasis::Person => $people,
                ChargeBasis::Vehicle => $lease->vehicles,
            };

            if ($from <= $to && $quantity > 0) {
                $days = (int) CarbonImmutable::parse($from)->diffInDays($to) + 1;
                $lines[] = $this->monthly(LineType::Charge, $charge->name, $quantity, $charge->amount, $charge->currency, $days, $period);
            }
        }

        return $lines;
    }

    private function monthly(LineType $type, ?string $name, int $quantity, int $price, Currency $currency, int $days, array $period): array
    {
        $whole = $days === $period['days_in_month'];
        // Part of a month is rounded to a cent, or to 100 riel.
        $step = $currency === Currency::KHR ? 100 : 1;

        return [
            'type' => $type,
            'name' => $name,
            'quantity' => $quantity,
            'unit_price' => $price,
            'days' => $whole ? null : $days,
            'days_in_month' => $whole ? null : $period['days_in_month'],
            'amount' => $whole ? $quantity * $price : Money::divide($quantity * $price * $days, $period['days_in_month'] * $step) * $step,
            'currency' => $currency,
        ];
    }
}
