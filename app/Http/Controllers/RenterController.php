<?php

namespace App\Http\Controllers;

use App\Enums\IdType;
use App\Http\Controllers\Concerns\PicksRenter;
use App\Models\Document;
use App\Models\LeaseOccupant;
use App\Models\Renter;
use App\Support\CurrentAccount;
use App\Support\Digits;
use App\Support\Phone;
use App\Support\Telegram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RenterController extends Controller
{
    use PicksRenter;

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->value());
        $digits = ltrim(preg_replace('/\D+/', '', Digits::latin($search)), '0');

        $renters = Renter::visible()
            ->when($search !== '', fn ($query) => $query->where(fn ($either) => $either
                ->whereLike('name', "%{$search}%")
                ->when($digits !== '', fn ($q) => $q->orWhereLike('phone', "%{$digits}%"))))
            ->with(['occupancies' => fn ($occupancy) => $occupancy
                ->whereNull('moved_out')
                ->whereHas('lease', fn ($lease) => $lease->visible()->where('status', 'active'))
                ->with('lease.room.building')])
            ->orderBy('name')->orderBy('id')->simplePaginate(30)->withQueryString();

        return Inertia::render('Renters/Index', [
            'renters' => $renters->getCollection()->map(fn (Renter $renter) => [
                'id' => $renter->ulid,
                'name' => $renter->name,
                'phone' => Phone::display($renter->phone),
                'rooms' => $renter->occupancies->map(fn (LeaseOccupant $o) => $o->lease->room->title())->unique()->values(),
            ]),
            'q' => $search,
            'newer' => $renters->previousPageUrl(),
            'older' => $renters->nextPageUrl(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Renters/Form', ['renter' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->askSamePerson($data['phone'] ?? null, $request->boolean('different_person'));
        $renter = Renter::create($data);

        return redirect()->route('renters.show', $renter)->with('success', __('messages.saved'));
    }

    public function show(Renter $renter, CurrentAccount $current, Telegram $telegram): Response
    {
        $canManage = $current->membership()->canManageProperty();
        $stays = $renter->occupancies()
            ->whereHas('lease', fn ($lease) => $lease->visible())
            ->with(['lease.room.building', ...($canManage ? ['lease.documents'] : [])])->latest('moved_in')->latest('id')->get();

        return Inertia::render('Renters/Show', [
            // ID details are only for owners and managers.
            'renter' => [
                'id' => $renter->ulid,
                'name' => $renter->name,
                'phone' => Phone::display($renter->phone),
                'nationality' => $renter->nationality,
                'id_type' => $canManage ? $renter->id_type : null,
                'id_number' => $canManage ? $renter->id_number : null,
            ],
            'telegram' => $canManage && $telegram->ready() ? [
                'connected' => $renter->telegram_chat_id !== null,
                'link' => $telegram->link($renter),
            ] : null,
            'stays' => $stays->map(fn (LeaseOccupant $stay) => [
                'id' => $stay->ulid,
                'lease' => $stay->lease->ulid,
                'room' => $stay->lease->room->title(),
                'status' => $stay->lease->status,
                'moved_in' => $stay->moved_in,
                'moved_out' => $stay->moved_out,
            ]),
            'agreements' => $canManage ? $stays->unique('lease_id')->map(fn (LeaseOccupant $stay) => [
                'lease' => $stay->lease->ulid,
                'room' => $stay->lease->room->title(),
                'status' => $stay->lease->status,
                'files' => $stay->lease->documents->sortByDesc('id')->map(fn (Document $d) => DocumentController::toArray($d))->values(),
            ])->values() : [],
            'documents' => $canManage ? $renter->documents()->latest('id')->get()->map(fn (Document $d) => DocumentController::toArray($d)) : [],
        ]);
    }

    public function edit(Renter $renter): Response
    {
        return Inertia::render('Renters/Form', [
            'renter' => [
                'id' => $renter->ulid,
                'phone' => Phone::display($renter->phone),
                ...$renter->only(['name', 'nationality', 'id_type', 'id_number']),
            ],
        ]);
    }

    public function update(Request $request, Renter $renter): RedirectResponse
    {
        $renter->update($this->validated($request));

        return redirect()->route('renters.show', $renter)->with('success', __('messages.saved'));
    }

    private function validated(Request $request): array
    {
        if ($request->filled('phone')) {
            $request->merge(['phone' => Phone::normalize($request->string('phone')->value()) ?? '!']);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'starts_with:+'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'id_type' => ['nullable', 'required_with:id_number', Rule::enum(IdType::class)],
            'id_number' => ['nullable', 'string', 'max:50'],
        ], ['phone.starts_with' => __('messages.phone_invalid')]);
    }
}
