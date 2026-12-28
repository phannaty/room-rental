<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Renter;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** For forms where you choose a renter from the list or add a new one on the spot. */
trait PicksRenter
{
    protected function renterRules(Request $request): array
    {
        if ($request->filled('new_phone')) {
            $request->merge(['new_phone' => Phone::normalize($request->string('new_phone')->value()) ?? '!']);
        }

        return [
            'renter' => ['required', 'string'],
            'new_name' => ['nullable', 'required_if:renter,new', 'string', 'max:100'],
            'new_phone' => ['nullable', 'string', 'starts_with:+'],
        ];
    }

    protected function renterMessages(): array
    {
        return [
            'renter.required' => __('messages.choose_renter'),
            'new_name.required_if' => __('messages.renter_name_needed'),
            'new_phone.starts_with' => __('messages.phone_invalid'),
        ];
    }

    /** Call inside a transaction, so a failed form does not leave a new renter behind. */
    protected function pickRenter(array $data): Renter
    {
        if ($data['renter'] === 'new') {
            return Renter::create(['name' => $data['new_name'], 'phone' => $data['new_phone'] ?? null]);
        }

        return Renter::where('ulid', $data['renter'])->first()
            ?? throw ValidationException::withMessages(['renter' => __('messages.choose_renter')]);
    }

    protected function renterOptions(): array
    {
        return Renter::orderBy('name')->get()->map(fn (Renter $renter) => [
            'id' => $renter->ulid,
            'name' => $renter->name,
            'phone' => Phone::display($renter->phone),
        ])->all();
    }
}
