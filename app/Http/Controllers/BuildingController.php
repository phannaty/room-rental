<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\MeterType;
use App\Enums\RoomStatus;
use App\Http\Controllers\Concerns\ReadsMoney;
use App\Models\Building;
use App\Models\Room;
use App\Support\CurrentAccount;
use App\Support\Dashboard;
use App\Support\Debts;
use App\Support\Money;
use App\Support\RoomLimit;
use App\Support\Today;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BuildingController extends Controller
{
    use ReadsMoney;

    public function index(CurrentAccount $current, Dashboard $dashboard): Response
    {
        $buildings = Building::visible()
            ->withCount([
                'rooms as active_count' => fn ($rooms) => $rooms->where('status', RoomStatus::Active),
                'rooms as repair_count' => fn ($rooms) => $rooms->where('status', RoomStatus::Repair),
                'rooms as vacant_count' => fn ($rooms) => $rooms->where('status', RoomStatus::Active)->whereDoesntHave('activeLease'),
            ])
            ->orderBy('name')->get();

        return Inertia::render('Buildings/Index', [
            'buildings' => $buildings->map(fn (Building $building) => [
                'id' => $building->ulid,
                'name' => $building->name,
                'address' => $building->address,
                'active' => $building->active_count,
                'repair' => $building->repair_count,
                'vacant' => $building->vacant_count,
            ]),
            // Plan use covers the whole business, so caretakers do not see it.
            'usage' => $current->membership()->canManageProperty() ? [
                'used' => RoomLimit::used(),
                'limit' => $current->account()->plan->room_limit,
            ] : null,
            'dashboard' => $current->membership()->canManageProperty() ? $dashboard->toArray($buildings) : null,
            'owed' => $current->membership()->canManageProperty() ? Debts::summary(Debts::open()) : null,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Buildings/Form', ['building' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $building = Building::create($this->validated($request));

        return redirect()->route('buildings.show', $building)->with('success', __('messages.saved'));
    }

    public function show(Building $building): Response
    {
        $today = Today::date();
        $rooms = $building->rooms()->with(['activeLease.mainRenter', 'activeLease.rents'])->get()
            ->sortBy('number', SORT_NATURAL)
            ->map(fn (Room $room) => [
                'id' => $room->ulid,
                'number' => $room->number,
                'floor' => $room->floor,
                'rent' => $room->activeLease?->rentOn($today) ?? $room->default_rent,
                'currency' => $room->activeLease?->currency ?? $room->currency,
                'status' => $room->status,
                'renter' => $room->activeLease?->mainRenter->name,
            ])->values();

        return Inertia::render('Buildings/Show', [
            'building' => $this->toArray($building),
            'rooms' => $rooms,
        ]);
    }

    public function edit(Building $building): Response
    {
        return Inertia::render('Buildings/Form', [
            'building' => [...$this->toArray($building), ...$this->prices($building), 'can_delete' => $building->rooms()->doesntExist()],
        ]);
    }

    public function update(Request $request, Building $building): RedirectResponse
    {
        $building->update($this->validated($request));

        return redirect()->route('buildings.show', $building)->with('success', __('messages.saved'));
    }

    public function destroy(Building $building): RedirectResponse
    {
        if ($building->rooms()->exists()) {
            return back()->withErrors(['delete' => __('messages.building_has_rooms')]);
        }

        $building->delete();

        return redirect()->route('home')->with('success', __('messages.deleted'));
    }

    private function validated(Request $request): array
    {
        $rules = $messages = [];
        foreach (MeterType::cases() as $type) {
            [$price, $currency] = [$type->value.'_price', $type->value.'_currency'];
            $rules[$currency] = ['required_with:'.$price, Rule::enum(Currency::class)];
            $money = $this->moneyRules($request, $price, Currency::tryFrom((string) $request->string($currency)));
            $rules[$price] = ['nullable', ...array_slice($money, 1)];
            $messages += $this->moneyMessages($price);
        }

        $data = $request->validate([
            ...$rules,
            'name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            // 28 is the last day that every month has.
            'billing_day' => ['required', 'integer', 'between:1,28'],
            'due_days' => ['required', 'integer', 'between:0,30'],
        ], $messages);

        foreach (MeterType::cases() as $type) {
            $price = $type->value.'_price';
            $data[$price] = ($data[$price] ?? '') === '' ? null : Money::toMinor($data[$price], Currency::from($data[$type->value.'_currency']));
        }

        return $data;
    }

    private function prices(Building $building): array
    {
        $prices = [];
        foreach (MeterType::cases() as $type) {
            [$price, $currency] = [$type->value.'_price', $type->value.'_currency'];
            $prices[$price] = $building->$price === null ? null : Money::toInput($building->$price, $building->$currency);
            $prices[$currency] = $building->$currency;
        }

        return $prices;
    }

    private function toArray(Building $building): array
    {
        return ['id' => $building->ulid, ...$building->only(['name', 'address', 'billing_day', 'due_days'])];
    }
}
