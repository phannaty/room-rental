<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Enums\DepositType;
use App\Enums\LeaseStatus;
use App\Enums\MembershipStatus;
use App\Enums\MeterType;
use App\Enums\Role;
use App\Enums\RoomStatus;
use App\Models\Account;
use App\Models\Building;
use App\Models\Lease;
use App\Models\Plan;
use App\Models\Renter;
use App\Models\Room;
use App\Models\User;
use App\Support\CurrentAccount;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Demo data for your own computer. Everyone's password is "password". */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must not be added to a live system.');
        }

        $user = fn (string $name, string $phone) => User::create([
            'name' => $name, 'phone' => $phone, 'password' => 'password', 'language' => 'en', 'must_change_password' => false,
        ]);
        $owner = $user('Sokha', '+85512000001');
        $manager = $user('Dara', '+85512000002');
        $caretaker = $user('Srey Mom', '+85512000003');

        $account = Account::open($owner, 'Sokha Rooms');
        $account->exchange_rate = 4000;
        $account->plan()->associate(Plan::where('code', 'standard')->first())->saveQuietly();

        app(CurrentAccount::class)->run($account, function () use ($account, $manager, $caretaker) {
            $account->memberships()->create(['user_id' => $manager->id, 'role' => Role::Manager, 'status' => MembershipStatus::Active]);
            $account->memberships()->create(['user_id' => $caretaker->id, 'role' => Role::Caretaker, 'status' => MembershipStatus::Active]);

            $first = Building::create(['name' => 'Toul Kork House', 'address' => 'Street 315, Toul Kork, Phnom Penh', 'billing_day' => 1, 'due_days' => 5]);
            $second = Building::create(['name' => 'Veng Sreng House', 'address' => 'Veng Sreng Blvd, Phnom Penh', 'billing_day' => 25, 'due_days' => 7]);
            $first->changePrice(MeterType::Electricity, 1000, Currency::KHR);
            $first->changePrice(MeterType::Water, 2000, Currency::KHR);
            $second->changePrice(MeterType::Electricity, 1200, Currency::KHR);
            $first->caretakers()->attach($caretaker->id, ['account_id' => $account->id]);

            foreach ([1, 2, 3] as $floor) {
                foreach (range(1, 6) as $n) {
                    $this->room($first, $floor.'0'.$n, $floor, $floor === 1 ? 6000 : 5000, Currency::USD, $floor.$n === '24' ? RoomStatus::Repair : RoomStatus::Active);
                }
            }
            foreach (range(1, 8) as $n) {
                $this->room($second, 'A'.$n, 0, 180000, Currency::KHR);
            }

            $this->lease('101', 'Chan Vanna', '+85512000101');
            $this->lease('102', 'Kim Bopha', '+85512000102', roommate: 'Kim Sreypov');
            $this->lease('A1', 'Sok Rithy', '+85512000103', special: true);
        });

        // A second business, to try switching.
        Account::open($owner, 'Riverside Rooms');
    }

    private function lease(string $number, string $name, string $phone, ?string $roommate = null, bool $special = false): void
    {
        $room = Room::firstWhere('number', $number);
        $starts = now('Asia/Phnom_Penh')->subMonths(3)->startOfMonth();
        $renter = Renter::create(['name' => $name, 'phone' => $phone, 'nationality' => 'Khmer']);

        $lease = new Lease([
            'starts_on' => $starts->toDateString(),
            'ends_on' => $starts->copy()->addYear()->subDay()->toDateString(),
            'rent' => $room->default_rent,
            'currency' => $room->currency,
            'status' => LeaseStatus::Active,
            'vehicles' => 1,
            'bills_from' => now('Asia/Phnom_Penh')->subMonth()->startOfMonth()->toDateString(),
            'is_special' => $special,
            'rent_locked_until' => $special ? $starts->copy()->addYears(2)->toDateString() : null,
        ]);
        $lease->room()->associate($room);
        $lease->mainRenter()->associate($renter);
        $lease->save();

        $lease->rents()->create(['amount' => $lease->rent, 'starts_on' => $lease->starts_on]);
        $lease->deposits()->create(['type' => DepositType::Received, 'amount' => $lease->rent, 'currency' => $lease->currency, 'happened_on' => $lease->starts_on]);
        $lease->occupants()->create(['renter_id' => $renter->id, 'moved_in' => $lease->starts_on]);
        foreach (['electricity' => 1250, 'water' => 310] as $type => $value) {
            $lease->readings()->create(['type' => $type, 'value' => $value, 'read_on' => $lease->bills_from, 'is_start' => true]);
        }
        if ($roommate) {
            $lease->occupants()->create(['renter_id' => Renter::create(['name' => $roommate])->id, 'moved_in' => $lease->starts_on]);
        }
    }

    private function room(Building $building, string $number, int $floor, int $rent, Currency $currency, RoomStatus $status = RoomStatus::Active): void
    {
        $room = new Room(['number' => $number, 'floor' => $floor, 'default_rent' => $rent, 'currency' => $currency, 'status' => $status]);
        $room->building()->associate($building)->save();
    }
}
