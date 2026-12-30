<?php

namespace App\Http\Middleware;

use App\Support\CurrentAccount;
use App\Support\Phone;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'locale' => fn () => app()->getLocale(),
            'flash' => fn () => $request->session()->get('success'),
            'same_renters' => fn () => $request->session()->get('same_renters'),
            'user' => fn () => $request->user() ? [
                'name' => $request->user()->name,
                'phone' => Phone::display($request->user()->phone),
                'must_change_password' => $request->user()->must_change_password,
                'is_admin' => $request->user()->is_admin,
            ] : null,
            'account' => function () {
                $membership = app(CurrentAccount::class)->membership();

                return $membership ? [
                    'name' => $membership->account->name,
                    'role' => $membership->role,
                    'support' => ! $membership->exists, // an admin is helping this landlord
                    'currency' => $membership->account->invoice_currency,
                    'can_manage_property' => $membership->canManageProperty(),
                    'can_manage_account' => $membership->isOwner(),
                ] : null;
            },
        ];
    }
}
