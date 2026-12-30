<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Support\Telegram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request, Telegram $telegram): Response
    {
        $user = $request->user();

        return Inertia::render('Profile', [
            'telegram' => $telegram->canConnect($user) ? [
                'connected' => $user->telegram_chat_id !== null,
                'link' => $telegram->link($user),
            ] : null,
            'morning' => $telegram->ready() && $user->managesBusiness() ? [
                'on' => $user->morning_message,
                'connected' => $user->telegram_chat_id !== null,
            ] : null,
        ]);
    }

    /** Needs the password: whoever connects a Telegram can also reset the password with it. */
    public function connectTelegram(Request $request, Telegram $telegram): RedirectResponse
    {
        abort_unless($telegram->canConnect($request->user()), 404);
        $request->validate(['telegram_password' => ['required', 'current_password']]);
        $request->user()->forceFill(['telegram_code' => Str::random(40), 'telegram_code_expires_at' => now()->addHour()])->save();

        return back();
    }

    public function disconnectTelegram(Request $request): RedirectResponse
    {
        abort_if($request->user()->is_admin, 404);
        $request->user()->disconnectTelegram();

        return back()->with('success', __('messages.saved'));
    }

    public function morning(Request $request): RedirectResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean']]);
        $request->user()->update(['morning_message' => $data['on']]);

        return back()->with('success', __('messages.saved'));
    }

    public function update(Request $request): RedirectResponse
    {
        $request->user()->update($request->validate(['name' => ['required', 'string', 'max:100']]));

        return back()->with('success', __('messages.saved'));
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'max:255', 'different:current_password', Password::min(8)],
        ]);
        $user = $request->user();
        $wasForced = $user->must_change_password;

        $user->changePassword($data['password'], keepSession: $request->session()->getId());

        return ($wasForced ? redirect()->route('home') : back())->with('success', __('messages.password_changed'));
    }

    public function language(Request $request): RedirectResponse
    {
        $data = $request->validate(['language' => ['required', Rule::in(SetLocale::LANGUAGES)]]);
        $request->session()->put('language', $data['language']);
        $request->user()?->update($data);

        return back();
    }
}
