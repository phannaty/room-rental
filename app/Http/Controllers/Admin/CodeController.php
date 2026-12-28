<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminCode;
use App\Support\Digits;
use App\Support\TelegramFailed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CodeController extends Controller
{
    public function __construct(private AdminCode $code) {}

    public function show(Request $request): Response|RedirectResponse
    {
        if (AdminCode::passed($request)) {
            return redirect()->route('admin.landlords');
        }

        return Inertia::render('Admin/Code', [
            'can_send' => $this->code->canSend($request->user()),
            'waiting' => $this->code->waiting($request->user()),
            'minutes' => AdminCode::MINUTES,
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        abort_unless($this->code->canSend($request->user()), 404);

        try {
            $sent = $this->code->send($request->user());
        } catch (TelegramFailed $error) {
            report($error);
            throw ValidationException::withMessages(['code' => __('messages.admin_code_failed')]);
        }

        if (! $sent) {
            throw ValidationException::withMessages(['code' => __('messages.admin_code_too_many')]);
        }

        return back();
    }

    public function check(Request $request): RedirectResponse
    {
        $request->merge(['code' => preg_replace('/\D+/', '', Digits::latin($request->string('code')->value()))]);
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        if (! $this->code->check($request->user(), $data['code'])) {
            throw ValidationException::withMessages(['code' => __('messages.admin_code_wrong')]);
        }

        $request->session()->regenerate();
        $request->session()->put(AdminCode::SESSION, $request->user()->id);

        return redirect()->route('admin.landlords');
    }
}
