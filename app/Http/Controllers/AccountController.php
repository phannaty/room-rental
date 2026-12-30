<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\MembershipStatus;
use App\Http\Middleware\ResolveAccount;
use App\Http\Middleware\SetLocale;
use App\Models\Account;
use App\Models\Membership;
use App\Models\User;
use App\Support\CurrentAccount;
use App\Support\Money;
use App\Support\Phone;
use App\Support\Telegram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function __construct(private CurrentAccount $current) {}

    public function index(Request $request): Response
    {
        $memberships = $request->user()->memberships()
            ->whereIn('status', [MembershipStatus::Active, MembershipStatus::Invited])
            ->with('account')->orderBy('id')->get();

        return Inertia::render('Accounts/Index', [
            'can_create' => ! $request->user()->ownsFreeBusiness(),
            'businesses' => $memberships->map(fn (Membership $membership) => [
                'id' => $membership->ulid,
                'name' => $membership->account->name,
                'role' => $membership->role,
                'invited' => $membership->status === MembershipStatus::Invited,
                'suspended' => $membership->account->status !== 'active',
                'current' => $membership->account_id === $this->current->account()?->id,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $account = DB::transaction(function () use ($request, $data) {
            // The lock stops two requests at the same moment from both passing the check.
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();

            if ($user->ownsFreeBusiness()) {
                throw ValidationException::withMessages(['name' => __('messages.one_free_business')]);
            }

            return Account::open($user, $data['name']);
        });
        $this->enter($request, $account->id);

        return redirect()->route('home')->with('success', __('messages.saved'));
    }

    public function switch(Request $request, string $ulid): RedirectResponse
    {
        $membership = $this->mine($request, $ulid, MembershipStatus::Active);
        $this->enter($request, $membership->account_id);

        return redirect()->route('home');
    }

    public function accept(Request $request, string $ulid): RedirectResponse
    {
        $membership = $this->mine($request, $ulid, MembershipStatus::Invited);
        $this->current->run($membership->account, fn () => $membership->update(['status' => MembershipStatus::Active]));
        $this->enter($request, $membership->account_id);

        return redirect()->route('home');
    }

    public function decline(Request $request, string $ulid): RedirectResponse
    {
        $membership = $this->mine($request, $ulid, MembershipStatus::Invited);
        $this->current->run($membership->account, fn () => $membership->update(['status' => MembershipStatus::Inactive]));

        return back();
    }

    public function edit(Telegram $telegram): Response
    {
        $account = $this->current->account();

        return Inertia::render('Accounts/Settings', [
            'telegram' => $telegram->ready(),
            'khqr' => collect(Currency::cases())->mapWithKeys(fn (Currency $currency) => [$currency->value => $account->khqrPath($currency) !== null]),
            'business' => [
                'name' => $account->name,
                'phone' => Phone::display($account->phone),
                'language' => $account->language,
                'reminders' => $account->reminders,
                'invoice_currency' => $account->invoice_currency,
                'exchange_rate' => $account->exchange_rate,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        if ($request->filled('phone')) {
            $request->merge(['phone' => Phone::normalize($request->string('phone')->value()) ?? '!']);
        }

        $request->merge(['exchange_rate' => Money::clean($request->input('exchange_rate')) ?: null]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'starts_with:+'],
            // The language renters read on Telegram. Each person picks their own for the app.
            'language' => ['sometimes', 'required', Rule::in(SetLocale::LANGUAGES)],
            'reminders' => ['sometimes', 'required', 'boolean'],
            'invoice_currency' => ['required', Rule::enum(Currency::class)],
            // The limits catch typing mistakes such as 41 or 41000.
            'exchange_rate' => ['nullable', 'integer', 'between:1000,10000'],
        ], ['phone.starts_with' => __('messages.phone_invalid')]);

        $this->current->account()->update($data);

        return back()->with('success', __('messages.saved'));
    }

    /** Choosing your own business also stops helping another one. */
    private function enter(Request $request, int $id): void
    {
        $request->session()->forget(ResolveAccount::SUPPORT);
        $request->session()->put('account_id', $id);
    }

    private function mine(Request $request, string $ulid, MembershipStatus $status): Membership
    {
        return $request->user()->memberships()
            ->where('ulid', $ulid)->where('status', $status)
            ->whereRelation('account', 'status', 'active')
            ->with(['account', 'user'])->firstOrFail();
    }
}
