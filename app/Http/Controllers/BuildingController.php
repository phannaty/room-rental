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
use App\Support\Telegram;
use App\Support\Today;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BuildingController extends Controller
{
    use ReadsMoney;

    /** Prices are saved apart, with their start date. */
    private const FIELDS = ['name', 'address', 'billing_day', 'due_days'];

    public function index(Request $request, CurrentAccount $current, Dashboard $dashboard, Telegram $telegram): Response
    {
        $buildings = Building::visible()->with('prices')
            ->withCount([
                'rooms as active_count' => fn ($rooms) => $rooms->where('status', RoomStatus::Active),
                'rooms as repair_count' => fn ($rooms) => $rooms->where('status', RoomStatus::Repair),
                'rooms as vacant_count' => fn ($rooms) => $rooms->where('status', RoomStatus::Active)->whereDoesntHave('activeLease'),
            ])
            ->orderBy('name')->get();

        $account = $current->account();
        $limit = $account->roomLimit();

        return Inertia::render('Buildings/Index', [
            'buildings' => $buildings->map(fn (Building $building) => [
                'id' => $building->ulid,
                'name' => $building->name,
                'address' => $building->address,
                'active' => $building->active_count,
                'repair' => $building->repair_count,
                'vacant' => $building->vacant_count,
            ]),
            // Only when it is full. How much of the plan is used is for the admin pages.
            'full_plan' => $current->membership()->canManageProperty() && $limit !== null && RoomLimit::used() >= $limit ? $limit : null,
            // Said from the first day, so the end of the free months is no surprise. A bigger plan is not free afterwards.
            'free_months' => $current->membership()->canManageProperty() && $account->freeUntil() && $account->plan->code === 'free'
                ? ['until' => $account->freeUntil(), 'limit' => $account->plan->room_limit] : null,
            'dashboard' => $current->membership()->canManageProperty() ? $dashboard->toArray($buildings) : null,
            // For everyone, caretakers too: each person has their own password.
            'remind_telegram' => $telegram->canConnect($request->user()) && $request->user()->telegram_chat_id === null,
            'owed' => $current->membership()->canManageProperty() ? Debts::summary(Debts::open()) : null,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Buildings/Form', ['building' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $building = DB::transaction(function () use ($data) {
            $building = Building::create(Arr::only($data, self::FIELDS));
            $this->savePrices($building, $data, null);

            return $building;
        });

        return redirect()->route('buildings.show', $building)->with('success', __('messages.saved'));
    }

    public function show(Building $building, CurrentAccount $current): Response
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
            // Prices are only for owners and managers.
            'prices' => $current->membership()->canManageProperty() ? (object) $building->meterPrices($today) : null,
        ]);
    }

    public function edit(Building $building): Response
    {
        return Inertia::render('Buildings/Form', [
            'building' => [...$this->toArray($building), ...$this->prices($building), 'today' => Today::date(), 'can_delete' => $building->rooms()->doesntExist() && $building->expenses()->doesntExist()],
        ]);
    }

    public function update(Request $request, Building $building): RedirectResponse
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($building, $data) {
            $building->update(Arr::only($data, self::FIELDS));
            $this->savePrices($building, $data, $data['prices_from'] ?? Today::date());
        });

        return redirect()->route('buildings.show', $building)->with('success', __('messages.saved'));
    }

    public function destroy(Building $building): RedirectResponse
    {
        if ($building->rooms()->exists()) {
            return back()->withErrors(['delete' => __('messages.building_has_rooms')]);
        }

        // Money rows are never deleted, also when they are voided.
        if ($building->expenses()->exists()) {
            return back()->withErrors(['delete' => __('messages.building_has_expenses')]);
        }

        $building->delete();

        return redirect()->route('home')->with('success', __('messages.deleted'));
    }

    private function validated(Request $request): array
    {
        $rules = $messages = [];
        foreach (MeterType::cases() as $type) {
            [$price, $currency, $billed] = [$type->value.'_price', $type->value.'_currency', $type->value.'_billed'];
            // Renters who pay EDC or the water company directly: no price, so no meter to read and no line on the invoice.
            $isBilled = $request->boolean($billed);
            if (! $isBilled) {
                $request->merge([$price => null]);
            }
            $rules[$billed] = ['required', 'boolean'];
            $messages["$billed.required"] = __('messages.choose_who_is_paid');
            $rules[$currency] = ['required_with:'.$price, Rule::enum(Currency::class)];
            $money = $this->moneyRules($request, $price, Currency::tryFrom((string) $request->string($currency)));
            $rules[$price] = $isBilled ? $money : ['nullable'];
            $messages += $this->moneyMessages($price);
        }

        $data = $request->validate([
            ...$rules,
            'name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            // 28 is the last day that every month has.
            'billing_day' => ['required', 'integer', 'between:1,28'],
            'due_days' => ['required', 'integer', 'between:0,30'],
            // Only used when a price changes.
            'prices_from' => ['nullable', 'date_format:Y-m-d'],
        ], $messages);

        foreach (MeterType::cases() as $type) {
            $price = $type->value.'_price';
            $data[$price] = ($data[$price] ?? '') === '' ? null : Money::toMinor($data[$price], Currency::from($data[$type->value.'_currency']));
        }

        return $data;
    }

    private function savePrices(Building $building, array $data, ?string $from): void
    {
        foreach (MeterType::cases() as $type) {
            $currency = Currency::tryFrom($data[$type->value.'_currency'] ?? '') ?? Currency::KHR;
            $building->changePrice($type, $data[$type->value.'_price'], $currency, $from);
        }
    }

    /** The newest prices, and the date of a price that has not started yet. */
    private function prices(Building $building): array
    {
        $prices = [];
        foreach (MeterType::cases() as $type) {
            $last = $building->lastPrice($type);
            $prices[$type->value.'_price'] = $last?->amount === null ? null : Money::toInput($last->amount, $last->currency);
            $prices[$type->value.'_currency'] = $last?->currency ?? Currency::KHR;
            $prices[$type->value.'_later'] = $last?->starts_on > Today::date() ? $last->starts_on : null;
        }

        return $prices;
    }

    private function toArray(Building $building): array
    {
        return ['id' => $building->ulid, ...$building->only(['name', 'address', 'billing_day', 'due_days'])];
    }
}
