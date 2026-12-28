<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('Profile');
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

        $user->forceFill([
            'password' => $data['password'],
            'must_change_password' => false,
            'remember_token' => Str::random(60),
        ])->save();

        // Sign out every other device.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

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
