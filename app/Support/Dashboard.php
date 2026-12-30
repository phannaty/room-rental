<?php

namespace App\Support;

use App\Enums\Currency;
use App\Enums\DepositType;
use App\Enums\LeaseStatus;
use App\Models\Building;
use App\Models\DepositEntry;
use App\Models\Lease;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** What an owner or manager sees first. It has money in it, so never send it to a caretaker. */
class Dashboard
{
    private const MONTHS = 6;

    private const ENDING_DAYS = 30;

    private const ROWS = 5;

    public function __construct(private InvoiceMaker $maker, private CurrentAccount $current) {}

    public function toArray(Collection $buildings): array
    {
        $today = Today::date();
        $active = Lease::where('status', LeaseStatus::Active)->with(['room.building', 'mainRenter', 'rents'])->get();

        return [
            'rent' => $this->monthlyRent($active, $today),
            'received' => $this->received($today),
            'to_bill' => $this->toBill($today),
            'ending' => $this->ending($active, $today),
            'deposits' => $this->depositsHeld(),
            'payments' => $this->latestPayments(),
            'setup' => $this->setup($buildings),
        ];
    }

    /** Rent of all running leases today. The two currencies are not mixed. */
    private function monthlyRent(Collection $leases, string $today): array
    {
        $sum = fn (Currency $currency) => $leases->where('currency', $currency)->sum(fn (Lease $lease) => $lease->rentOn($today));

        return ['usd' => $sum(Currency::USD), 'khr' => $sum(Currency::KHR)];
    }

    /** Money received in each of the last months, oldest first. Each payment uses the rate of its own invoice. */
    private function received(string $today): array
    {
        $first = CarbonImmutable::parse($today)->startOfMonth()->subMonths(self::MONTHS - 1);
        $rows = Payment::valid()->where('payments.paid_on', '>=', $first->toDateString())
            ->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->groupBy('payments.paid_on', 'invoices.exchange_rate')
            ->selectRaw('payments.paid_on, invoices.exchange_rate, sum(payments.value) as total, count(*) as payments')
            ->toBase()->get()
            ->groupBy(fn (object $row) => substr($row->paid_on, 0, 7));

        return collect(range(0, self::MONTHS - 1))->map(function (int $i) use ($first, $rows) {
            $month = $first->addMonths($i)->format('Y-m');
            $paid = $rows->get($month, collect());

            return [
                'month' => $month,
                'usd' => $paid->groupBy('exchange_rate')->map(fn ($same, $rate) => Money::divide((int) $same->sum('total'), (int) $rate))->sum(),
                'khr' => Money::divide((int) $paid->sum('total'), 100),
                'count' => (int) $paid->sum('payments'),
            ];
        })->all();
    }

    /** Buildings with months that are over and have no invoice yet. */
    private function toBill(string $today): array
    {
        return Lease::unbilled()->with('room.building')
            ->withMax(['invoices as billed_until' => fn ($invoice) => $invoice->valid()], 'period_to')->get()
            ->filter(function (Lease $lease) use ($today) {
                $period = $this->maker->nextPeriod($lease);

                return $period !== null && ($lease->ended_on !== null || $period['to'] < $today);
            })
            ->groupBy('room.building_id')
            ->map(fn (Collection $leases) => [
                'id' => $leases->first()->room->building->ulid,
                'name' => $leases->first()->room->building->name,
                'count' => $leases->count(),
            ])->sortBy('name')->values()->all();
    }

    /** Running leases whose agreed end is near, or already past. */
    private function ending(Collection $leases, string $today): array
    {
        $until = CarbonImmutable::parse($today)->addDays(self::ENDING_DAYS)->toDateString();
        $ending = $leases->filter(fn (Lease $lease) => $lease->ends_on !== null && $lease->ends_on <= $until)->sortBy('ends_on');

        return [
            'count' => $ending->count(),
            'leases' => $ending->take(self::ROWS)->map(fn (Lease $lease) => [
                'id' => $lease->ulid,
                'renter' => $lease->mainRenter->name,
                'room' => $lease->room->title(),
                'ends_on' => $lease->ends_on,
                'past' => $lease->ends_on < $today,
            ])->values()->all(),
        ];
    }

    /** Ended leases whose deposit is not refunded or deducted yet, the oldest first. */
    private function depositsHeld(): array
    {
        // The same sum as Lease::depositBalance(), for all leases at once.
        $sum = 'sum(case when type = ? then amount else -amount end)';
        $received = DepositType::Received->value;
        $held = DepositEntry::valid()->whereHas('lease', fn ($lease) => $lease->where('status', LeaseStatus::Ended))
            ->groupBy('lease_id', 'currency')->orderByDesc('currency')
            ->selectRaw("lease_id, currency, {$sum} as held", [$received])->havingRaw("{$sum} > 0", [$received])
            ->toBase()->get()->groupBy('lease_id');

        return [
            'count' => $held->count(),
            'leases' => Lease::whereKey($held->keys())->with(['room.building', 'mainRenter'])
                ->orderBy('ended_on')->orderBy('id')->limit(self::ROWS)->get()
                ->map(fn (Lease $lease) => [
                    'id' => $lease->ulid,
                    'renter' => $lease->mainRenter->name,
                    'room' => $lease->room->title(),
                    'ended_on' => $lease->ended_on,
                    'held' => $held[$lease->id]->map(fn (object $row) => ['amount' => (int) $row->held, 'currency' => $row->currency])->all(),
                ])->all(),
        ];
    }

    private function latestPayments(): array
    {
        return Payment::valid()->with('invoice')->latest('paid_on')->latest('id')->limit(self::ROWS)->get()
            ->map(fn (Payment $payment) => [
                'id' => $payment->ulid,
                'invoice' => $payment->invoice->ulid,
                'renter' => $payment->invoice->renter_name,
                'room' => $payment->invoice->room_title,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'method' => $payment->method,
                'paid_on' => $payment->paid_on,
            ])->all();
    }

    /** The first steps of a new business. Null when it is ready to make invoices. */
    private function setup(Collection $buildings): ?array
    {
        $rate = $this->current->account()->exchange_rate !== null;
        $lease = Lease::whereNotNull('bills_from')->exists();

        if ($rate && $lease) {
            return null;
        }

        return [
            'building' => $buildings->first()?->ulid,
            'rooms' => $buildings->sum(fn (Building $building) => $building->active_count + $building->repair_count) > 0,
            'rate' => $rate,
            'prices' => $buildings->contains(fn (Building $building) => $building->meterTypes() !== []),
            'lease' => $lease,
        ];
    }
}
