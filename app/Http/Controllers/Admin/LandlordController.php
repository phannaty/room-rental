<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Enums\RoomStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveAccount;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Building;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Room;
use App\Support\CurrentAccount;
use App\Support\Digits;
use App\Support\Phone;
use App\Support\RoomLimit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * For the people who run Serei Rooms. To help a landlord, they open the business and
 * then work in the normal pages. Every opening and change is in the landlord's own log.
 */
class LandlordController extends Controller
{
    private const ACTIONS = ['account.created', 'account.plan_changed', 'account.suspended', 'account.reopened', 'account.support_opened'];

    public function __construct(private CurrentAccount $current) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->value());
        $digits = ltrim(preg_replace('/\D+/', '', Digits::latin($search)), '0');

        $accounts = Account::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($either) => $either
                ->whereLike('name', "%{$search}%")
                ->orWhereHas('memberships', fn ($member) => $member->where('role', Role::Owner)->whereHas('user', fn ($user) => $user
                    ->whereLike('name', "%{$search}%")
                    ->when($digits !== '', fn ($q) => $q->orWhereLike('phone', "%{$digits}%"))))
                ->when($digits !== '', fn ($q) => $q->orWhereLike('phone', "%{$digits}%"))))
            ->with(['plan', 'memberships.user'])->latest('id')->simplePaginate(30)->withQueryString();

        $rooms = $this->roomCounts($accounts->getCollection());

        return Inertia::render('Admin/Landlords', [
            'totals' => ['all' => Account::count(), 'suspended' => Account::where('status', 'suspended')->count()],
            'landlords' => $accounts->getCollection()->map(fn (Account $account) => $this->summary($account, $rooms[$account->id] ?? 0)),
            'q' => $search,
            'newer' => $accounts->previousPageUrl(),
            'older' => $accounts->nextPageUrl(),
        ]);
    }

    public function show(Account $account): Response
    {
        $account->load(['plan', 'memberships.user']);

        return Inertia::render('Admin/Landlord', $this->current->run($account, fn () => [
            'landlord' => [
                ...$this->summary($account, RoomLimit::used()),
                'phone' => Phone::display($account->phone),
                'plan_code' => $account->plan->code,
                'joined' => $account->created_at->toIso8601String(),
                'last_active' => AuditLog::latest('id')->first()?->created_at->toIso8601String(),
                'buildings' => Building::count(),
                'staff' => $account->memberships->where('status', MembershipStatus::Active)->count(),
            ],
            'plans' => Plan::orderBy('id')->get()->map(fn (Plan $plan) => $plan->only(['code', 'name', 'room_limit'])),
            'logs' => AuditLog::with('user')->whereIn('action', self::ACTIONS)->latest('id')->limit(30)->get()->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'user' => $log->user?->name,
                'at' => $log->created_at->toIso8601String(),
                'before' => $log->action === 'account.plan_changed' ? $log->before['plan'] : null,
                'after' => $log->action === 'account.plan_changed' ? $log->after['plan'] : ($log->after['reason'] ?? null),
            ]),
        ]));
    }

    /** A smaller plan never removes rooms. The landlord only cannot add more. */
    public function plan(Request $request, Account $account): RedirectResponse
    {
        $data = $request->validate(['plan' => ['required', 'string', Rule::exists('plans', 'code')]]);

        $this->change($account, function (Account $account) use ($data) {
            $plan = Plan::where('code', $data['plan'])->firstOrFail();
            $old = $account->plan;

            if ($plan->isNot($old)) {
                $account->plan()->associate($plan)->saveQuietly();
                $account->audit('plan_changed', ['plan' => $old->name], ['plan' => $plan->name]);
            }
        });

        return back()->with('success', __('messages.saved'));
    }

    /** Nobody can open the business until it is reopened. Nothing is deleted. */
    public function suspend(Request $request, Account $account): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->setStatus($account, 'suspended', 'suspended', ['reason' => $data['reason']]);

        return back()->with('success', __('messages.saved'));
    }

    public function reopen(Account $account): RedirectResponse
    {
        $this->setStatus($account, 'active', 'reopened');

        return back()->with('success', __('messages.saved'));
    }

    /** Work inside the business with the rights of an owner, to help the landlord. */
    public function open(Request $request, Account $account): RedirectResponse
    {
        $this->current->run($account, fn () => $account->audit('support_opened'));
        $request->session()->put(ResolveAccount::SUPPORT, $account->id);

        return redirect()->route('home');
    }

    public function leave(Request $request): RedirectResponse
    {
        $account = Account::find($request->session()->pull(ResolveAccount::SUPPORT));

        return $account ? redirect()->route('admin.landlords.show', $account) : redirect()->route('admin.landlords');
    }

    private function setStatus(Account $account, string $status, string $action, array $after = []): void
    {
        $this->change($account, function (Account $account) use ($status, $action, $after) {
            if ($account->status !== $status) {
                $account->forceFill(['status' => $status])->saveQuietly();
                $account->audit($action, [], $after);
            }
        });
    }

    private function change(Account $account, callable $work): void
    {
        DB::transaction(function () use ($account, $work) {
            $account = Account::whereKey($account->id)->lockForUpdate()->with('plan')->firstOrFail();
            $this->current->run($account, fn () => $work($account));
        });
    }

    private function summary(Account $account, int $rooms): array
    {
        return [
            'id' => $account->ulid,
            'name' => $account->name,
            'plan' => $account->plan->name,
            'room_limit' => $account->roomLimit(),
            'free_until' => $account->freeUntil(),
            'rooms' => $rooms,
            'suspended' => $account->status !== 'active',
            'owners' => $account->memberships
                ->filter(fn (Membership $member) => $member->role === Role::Owner && $member->status === MembershipStatus::Active)
                ->map(fn (Membership $member) => ['name' => $member->user->name, 'phone' => Phone::display($member->user->phone)])->values(),
        ];
    }

    /** One of the few places that reads across businesses. It returns numbers only. */
    private function roomCounts(Collection $accounts): array
    {
        return Room::withoutGlobalScope('account')->whereIn('account_id', $accounts->modelKeys())
            ->where('status', '!=', RoomStatus::Retired)
            ->selectRaw('account_id, count(*) as total')->groupBy('account_id')->pluck('total', 'account_id')->all();
    }
}
