<?php

namespace Tests;

use App\Enums\Currency;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Building;
use App\Models\Lease;
use App\Models\Renter;
use App\Models\Room;
use App\Models\User;
use App\Support\CurrentAccount;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** A business with its owner: [$account, $owner]. */
    protected function business(string $name = 'My Rooms'): array
    {
        $owner = User::factory()->create();

        return [Account::open($owner, $name), $owner];
    }

    protected function member(Account $account, Role $role, MembershipStatus $status = MembershipStatus::Active): User
    {
        $user = User::factory()->create();
        $this->within($account, fn () => $account->memberships()->create(['user_id' => $user->id, 'role' => $role, 'status' => $status]));

        return $user;
    }

    protected function building(Account $account, string $name = 'House A'): Building
    {
        return $this->within($account, fn () => Building::create(['name' => $name, 'address' => null, 'billing_day' => 1, 'due_days' => 5]));
    }

    protected function room(Building $building, string $number = '101', string $status = 'active'): Room
    {
        return $this->within($building->account()->first(), function () use ($building, $number, $status) {
            $room = new Room(['number' => $number, 'floor' => 1, 'default_rent' => 5000, 'currency' => Currency::USD, 'status' => $status]);
            $room->building()->associate($building)->save();

            return $room;
        });
    }

    /** A lease with one renter, in a new room. */
    protected function lease(Account $account, array $terms = [], string $number = '101', bool $start = false, string $house = 'House A'): Lease
    {
        $building = $this->within($account, fn () => Building::firstWhere('name', $house)) ?? $this->building($account, $house);
        $room = $this->room($building, $number);

        return $this->within($account, function () use ($room, $terms, $start) {
            $renter = Renter::create(['name' => 'Renter '.$room->number]);
            $lease = new Lease([...['starts_on' => '2027-01-01', 'rent' => 5000, 'currency' => Currency::USD], ...$terms]);
            $lease->room()->associate($room);
            $lease->mainRenter()->associate($renter);
            $lease->status = $start ? 'active' : 'draft';
            $lease->bills_from = $start ? $lease->starts_on : null;
            $lease->save();
            $lease->occupants()->create(['renter_id' => $renter->id, 'moved_in' => $lease->starts_on]);
            if ($start) {
                $lease->rents()->create(['amount' => $lease->rent, 'starts_on' => $lease->starts_on]);
            }

            return $lease->fresh();
        });
    }

    protected function within(Account $account, Closure $work): mixed
    {
        return app(CurrentAccount::class)->run($account, $work);
    }

    protected function roomForm(array $changes = []): array
    {
        return [...['from' => '101', 'to' => '', 'floor' => 1, 'rent' => '50', 'currency' => 'USD'], ...$changes];
    }
}
