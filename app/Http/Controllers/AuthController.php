<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function showLogin(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $phone = Phone::normalize($data['phone']);

        // One limit per phone from one place, and a wider one per address.
        $limits = ['login:'.$phone.'|'.$request->ip() => 5, 'login-ip:'.$request->ip() => 50];

        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages([
                    'phone' => __('messages.too_many_logins', ['seconds' => RateLimiter::availableIn($key)]),
                ]);
            }
        }

        if (! $phone || ! Auth::attempt(['phone' => $phone, 'password' => $data['password']], $request->boolean('remember'))) {
            foreach (array_keys($limits) as $key) {
                RateLimiter::hit($key);
            }

            throw ValidationException::withMessages(['phone' => __('messages.login_failed')]);
        }

        RateLimiter::clear(array_key_first($limits));
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    public function showRegister(): Response
    {
        return Inertia::render('Auth/Register');
    }

    public function register(Request $request): RedirectResponse
    {
        $request->merge(['phone' => Phone::normalize($request->string('phone')->value()) ?? '']);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'business' => ['required', 'string', 'max:100'],
            'phone' => ['required', Rule::unique('users')],
            'password' => ['required', 'confirmed', 'max:255', Password::min(8)],
        ], [
            'phone.required' => __('messages.phone_invalid'),
            'phone.unique' => __('messages.phone_taken'),
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'language' => app()->getLocale(),
                'must_change_password' => false,
            ]);
            Account::open($user, $data['business']);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('home');
    }

    public function logout(Request $request): RedirectResponse
    {
        $language = app()->getLocale();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('language', $language);

        return redirect()->route('login');
    }
}
