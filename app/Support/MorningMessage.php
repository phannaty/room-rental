<?php

namespace App\Support;

use App\Enums\Currency;
use App\Enums\LeaseStatus;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Membership;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Tells owners and managers on Telegram what to do: read meters, make invoices, ask for late money.
 * It has money in it, so never send it to a caretaker.
 */
class MorningMessage
{
    /** Days before the month ends: the first and the last day to read the meters. */
    private const METER_DAYS = [InvoiceMaker::EARLY_READING_DAYS, 0];

    /** Days after the month ended, or after the due date. Not every day, or people stop reading it. */
    private const LATE_DAYS = [1, 4, 8];

    private const ROWS = 10;

    public function __construct(private Telegram $telegram, private CurrentAccount $current, private InvoiceMaker $maker) {}

    /** Send today's message of every business, and return how many were sent. */
    public function sendAll(): int
    {
        if (! $this->telegram->ready()) {
            return 0;
        }

        $sent = 0;
        foreach (Account::where('status', 'active')->orderBy('id')->lazyById() as $account) {
            try {
                $sent += $this->current->run($account, fn () => $this->sendFor($account));
            } catch (Throwable $error) {
                report($error); // One problem must not stop the other businesses.
            }
        }

        return $sent;
    }

    private function sendFor(Account $account): int
    {
        $people = $account->memberships()->with('user')
            ->where('status', MembershipStatus::Active)->whereIn('role', [Role::Owner, Role::Manager])
            ->whereHas('user', fn ($user) => $user->where('morning_message', true)->whereNotNull('telegram_chat_id'))
            ->orderBy('id')->get();
        $work = $people->isEmpty() ? null : $this->work();

        return $work === null ? 0 : $people->filter(fn (Membership $member) => $this->send($account, $member, $work))->count();
    }

    private function send(Account $account, Membership $member, array $work): bool
    {
        // Saved before sending, so it can never be sent twice. A failed one is not tried again today.
        $today = Today::date();
        $first = $account->memberships()->whereKey($member->id)
            ->where(fn ($query) => $query->whereNull('morning_sent_on')->orWhere('morning_sent_on', '<', $today))
            ->update(['morning_sent_on' => $today]) === 1;

        if (! $first) {
            return false;
        }

        try {
            $this->telegram->text($member->user->telegram_chat_id, $this->write($account, $member, $work));
        } catch (Throwable $error) {
            report($error);

            return false;
        }

        return true;
    }

    /** Everything that is open, or null when today is not a day to write about it. */
    private function work(): ?array
    {
        $today = CarbonImmutable::parse(Today::date());
        [$meters, $metersToday] = $this->meters($today);
        [$bill, $billToday] = $this->bill($today);
        $late = Debts::open()->filter->isOverdue()->values();
        $lateToday = $late->contains(fn (Invoice $invoice) => $this->isLateDay($invoice->due_on, $today));

        return $metersToday || $billToday || $lateToday ? compact('meters', 'bill', 'late') : null;
    }

    /** Buildings in the last days of their month, with rooms that have no reading yet. */
    private function meters(CarbonImmutable $today): array
    {
        $leases = Lease::where('status', LeaseStatus::Active)->whereNotNull('bills_from')->where('bills_from', '<=', $today->toDateString())
            ->with(['room.building.prices', 'room.meterRules'])->withMax(['invoices as billed_until' => fn ($invoice) => $invoice->valid()], 'period_to')->get()
            ->filter(fn (Lease $lease) => $this->daysLeft($lease, $today) <= InvoiceMaker::EARLY_READING_DAYS);
        Meters::load($leases);
        $leases = $leases->filter(function (Lease $lease) use ($today) {
            [$from, $to] = InvoiceMaker::month($lease->room->building, $today);

            return $this->maker->needsReading($lease, max($from->toDateString(), $lease->bills_from), $to->toDateString());
        });

        return [
            $this->perBuilding($leases, fn (Lease $lease) => InvoiceMaker::month($lease->room->building, $today)[1]->toDateString()),
            $leases->contains(fn (Lease $lease) => in_array($this->daysLeft($lease, $today), self::METER_DAYS, true)),
        ];
    }

    /** Buildings with months that are over and have no invoice yet. */
    private function bill(CarbonImmutable $today): array
    {
        $leases = $this->maker->waiting();

        return [
            $this->perBuilding($leases),
            $leases->contains(function (Lease $lease) use ($today) {
                $lastMonth = InvoiceMaker::month($lease->room->building, $today)[0]->subDay()->toDateString();

                return $this->isLateDay($lease->ended_on ?? $lastMonth, $today);
            }),
        ];
    }

    private function daysLeft(Lease $lease, CarbonImmutable $today): int
    {
        return (int) $today->diffInDays(InvoiceMaker::month($lease->room->building, $today)[1]);
    }

    private function isLateDay(string $date, CarbonImmutable $today): bool
    {
        return in_array((int) CarbonImmutable::parse($date)->diffInDays($today), self::LATE_DAYS, true);
    }

    private function perBuilding(Models $leases, ?callable $until = null): Collection
    {
        return $leases->toBase()->groupBy('room.building_id')->map(fn (Collection $same) => [
            'building' => $same->first()->room->building->name,
            'count' => $same->count(),
            'until' => $until ? $until($same->first()) : null,
        ])->sortBy('building')->values();
    }

    /** In the language this person uses in the app. */
    private function write(Account $account, Membership $member, array $work): string
    {
        $say = fn (string $key, array $values = []) => __("messages.$key", $values, $member->user->language);
        $part = fn (string $title, Collection $rows, callable $line) => $rows->isEmpty() ? [] : [
            '',
            $say($title),
            ...$rows->take(self::ROWS)->map($line),
            ...($rows->count() > self::ROWS ? [$say('morning_more', ['count' => $rows->count() - self::ROWS])] : []),
        ];

        return implode("\n", [
            $account->name,
            $say('morning_hello', ['name' => $member->user->name]),
            ...$part('morning_meters', $work['meters'], fn (array $row) => $say('morning_until', [
                'building' => $row['building'], 'count' => $row['count'], 'date' => CarbonImmutable::parse($row['until'])->format('d/m/Y'),
            ])),
            ...$part('morning_bill', $work['bill'], fn (array $row) => $say('morning_building', ['building' => $row['building'], 'count' => $row['count']])),
            ...$part('morning_late', $work['late'], function (Invoice $invoice) use ($say) {
                $left = $invoice->remaining();

                return $say('morning_renter', [
                    'renter' => $invoice->renter_name, 'room' => $invoice->room_title,
                    'usd' => Money::display($left['usd'], Currency::USD), 'khr' => Money::display($left['khr'], Currency::KHR),
                ]);
            }),
            '',
            config('app.url'),
            $say('morning_off'),
        ]);
    }
}
