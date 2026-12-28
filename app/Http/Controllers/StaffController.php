<?php

namespace App\Http\Controllers;

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Building;
use App\Models\Membership;
use App\Models\User;
use App\Support\CurrentAccount;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    public function __construct(private CurrentAccount $current) {}

    public function index(): Response
    {
        $buildings = Building::with('caretakers')->get();
        $staff = $this->current->account()->memberships()->with('user')->orderBy('id')->get();

        return Inertia::render('Staff/Index', [
            'staff' => $staff->map(fn (Membership $membership) => [
                'id' => $membership->ulid,
                'name' => $membership->user->name,
                'phone' => Phone::display($membership->user->phone),
                'role' => $membership->role,
                'status' => $membership->status,
                'is_me' => $membership->user_id === $this->current->membership()->user_id,
                'buildings' => $membership->isCaretaker()
                    ? $buildings->filter(fn ($b) => $b->caretakers->contains('id', $membership->user_id))->pluck('name')->values()
                    : [],
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Staff/Form', ['member' => null, 'buildings' => $this->buildingOptions()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['phone' => Phone::normalize($request->string('phone')->value()) ?? '']);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required'],
            'password' => ['required', 'max:255', Password::min(8)],
            ...$this->roleRules(),
        ], ['phone.required' => __('messages.phone_invalid')]);

        DB::transaction(function () use ($data) {
            $account = $this->current->account();
            $user = User::where('phone', $data['phone'])->first();

            if ($user && $account->memberships()->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['phone' => __('messages.already_staff')]);
            }

            // Someone who already has a login keeps their own name and password,
            // and must accept before they join.
            $status = $user ? MembershipStatus::Invited : MembershipStatus::Active;
            $user ??= User::create([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'language' => app()->getLocale(),
                'must_change_password' => true,
            ]);

            $membership = $account->memberships()->create([
                'user_id' => $user->id, 'role' => $data['role'], 'status' => $status,
            ]);
            $this->assignBuildings($membership, $data['buildings'] ?? []);
        });

        return redirect()->route('staff.index')->with('success', __('messages.staff_added'));
    }

    public function edit(string $ulid): Response
    {
        $membership = $this->find($ulid);

        return Inertia::render('Staff/Form', [
            'member' => [
                'id' => $membership->ulid,
                'name' => $membership->user->name,
                'phone' => Phone::display($membership->user->phone),
                'role' => $membership->role,
                'status' => $membership->status,
                'buildings' => Building::whereHas('caretakers', fn ($q) => $q->whereKey($membership->user_id))->pluck('ulid'),
            ],
            'buildings' => $this->buildingOptions(),
        ]);
    }

    public function update(Request $request, string $ulid): RedirectResponse
    {
        $membership = $this->find($ulid);
        $data = $request->validate([...$this->roleRules(), 'active' => ['required', 'boolean']]);

        DB::transaction(function () use ($membership, $data) {
            // Lock first, so two owners cannot remove each other at the same moment.
            Account::whereKey($membership->account_id)->lockForUpdate()->first();
            $membership->refresh();

            $membership->update(['role' => $data['role'], 'status' => $this->nextStatus($membership, (bool) $data['active'])]);

            $owners = $this->current->account()->memberships()
                ->where('role', Role::Owner)->where('status', MembershipStatus::Active)->count();
            if ($owners === 0) {
                throw ValidationException::withMessages(['role' => __('messages.last_owner')]);
            }

            $this->assignBuildings($membership, $data['buildings'] ?? []);
        });

        return redirect()->route('staff.index')->with('success', __('messages.saved'));
    }

    /** Turning a person back on asks them again, unless they are already active. */
    private function nextStatus(Membership $membership, bool $active): MembershipStatus
    {
        if (! $active) {
            return MembershipStatus::Inactive;
        }

        return $membership->status === MembershipStatus::Inactive ? MembershipStatus::Invited : $membership->status;
    }

    /** You cannot edit your own role: another owner has to. */
    private function find(string $ulid): Membership
    {
        return $this->current->account()->memberships()->with('user')
            ->where('user_id', '!=', $this->current->membership()->user_id)
            ->where('ulid', $ulid)->firstOrFail();
    }

    private function roleRules(): array
    {
        return [
            'role' => ['required', Rule::enum(Role::class)],
            'buildings' => ['array'],
            'buildings.*' => ['string'],
        ];
    }

    private function buildingOptions(): array
    {
        return Building::orderBy('name')->get()->map(fn ($b) => ['id' => $b->ulid, 'name' => $b->name])->all();
    }

    /** Only caretakers are tied to buildings. Unknown or foreign ids are ignored by the account filter. */
    private function assignBuildings(Membership $membership, array $ulids): void
    {
        $chosen = $membership->isCaretaker() ? Building::whereIn('ulid', $ulids)->orderBy('name')->get() : collect();
        $before = Building::whereHas('caretakers', fn ($q) => $q->whereKey($membership->user_id))->orderBy('name')->get();

        if ($chosen->pluck('id')->all() === $before->pluck('id')->all()) {
            return;
        }

        foreach ($before->diff($chosen) as $building) {
            $building->caretakers()->detach($membership->user_id);
        }
        foreach ($chosen->diff($before) as $building) {
            $building->caretakers()->attach($membership->user_id, ['account_id' => $membership->account_id]);
        }

        $membership->audit('buildings_changed',
            ['buildings' => $before->pluck('name')->implode(', ')],
            ['buildings' => $chosen->pluck('name')->implode(', ')]);
    }
}
