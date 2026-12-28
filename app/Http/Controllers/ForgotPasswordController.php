<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Digits;
use App\Support\PasswordCode;
use App\Support\Phone;
use App\Support\Telegram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ForgotPasswordController extends Controller
{
    private const PHONE = 'password_code_phone';

    public function __construct(private PasswordCode $code) {}

    public function show(Telegram $telegram): Response
    {
        return Inertia::render('Auth/Forgot', ['ready' => $telegram->ready()]);
    }

    /** The answer is the same for every number, with a login or not. */
    public function send(Request $request): RedirectResponse
    {
        $phone = Phone::normalize($request->string('phone')->value());

        if (! $phone) {
            throw ValidationException::withMessages(['phone' => __('messages.phone_invalid')]);
        }
        if (! $this->code->send($phone)) {
            throw ValidationException::withMessages(['phone' => __('messages.password_code_too_many')]);
        }

        $request->session()->put(self::PHONE, $phone);

        return redirect()->route('password.code');
    }

    public function edit(Request $request): Response|RedirectResponse
    {
        $phone = $request->session()->get(self::PHONE);

        return $phone
            ? Inertia::render('Auth/Reset', ['phone' => Phone::display($phone), 'minutes' => PasswordCode::MINUTES])
            : redirect()->route('password.forgot');
    }

    public function update(Request $request): RedirectResponse
    {
        $phone = $request->session()->get(self::PHONE);

        if (! $phone) {
            return redirect()->route('password.forgot');
        }

        // The password is checked first, so a short one does not use up the code.
        $request->merge(['code' => preg_replace('/\D+/', '', Digits::latin($request->string('code')->value()))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'password' => ['required', 'confirmed', 'max:255', Password::min(8)],
        ]);

        $done = $this->code->redeem($phone, $data['code'], function (User $user) use ($data) {
            $user->changePassword($data['password']);
            Auth::login($user);
        });

        if (! $done) {
            throw ValidationException::withMessages(['code' => __('messages.password_code_wrong')]);
        }

        $request->session()->forget(self::PHONE);
        $request->session()->regenerate();

        return redirect()->route('home')->with('success', __('messages.password_changed'));
    }
}
