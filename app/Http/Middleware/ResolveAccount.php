<?php

namespace App\Http\Middleware;

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Membership;
use App\Support\AdminCode;
use App\Support\CurrentAccount;
use Closure;
use Illuminate\Http\Request;

/** Works out which business the user is in. Membership is checked again on every request. */
class ResolveAccount
{
    /** Session key: the business an admin is helping. */
    public const SUPPORT = 'support_account_id';

    public function __construct(private CurrentAccount $current) {}

    public function handle(Request $request, Closure $next, string $mode = 'required')
    {
        $this->current->clear();

        if ($support = $this->support($request)) {
            $this->current->set($support->account, $support);

            return $next($request);
        }

        $memberships = $request->user()->openMemberships();
        $membership = $memberships->firstWhere('account_id', $request->session()->get('account_id'))
            ?? $memberships->first();

        // Profile and business pages also work for someone with no business yet.
        if (! $membership && $mode === 'optional') {
            return $next($request);
        }

        if (! $membership) {
            return redirect()->route($request->user()->is_admin ? 'admin.landlords' : 'accounts.index');
        }

        $request->session()->put('account_id', $membership->account_id);
        $this->current->set($membership->account, $membership);

        return $next($request);
    }

    /**
     * An admin who opened a landlord's business to help. They get the rights of an
     * owner through a membership that is never saved, so they are not in the staff list.
     */
    private function support(Request $request): ?Membership
    {
        $id = $request->session()->get(self::SUPPORT);
        $account = $id && AdminCode::passed($request) ? Account::with('plan')->find($id) : null;

        return $account
            ? (new Membership(['user_id' => $request->user()->id, 'role' => Role::Owner, 'status' => MembershipStatus::Active]))
                ->forceFill(['account_id' => $account->id])->setRelation('account', $account)
            : null;
    }
}
