<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Models\Document;
use App\Support\CurrentAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The landlord's own KHQR pictures. Only an owner can change them, because renters pay to them. */
class KhqrController extends Controller
{
    public function __construct(private CurrentAccount $current) {}

    public function show(Currency $currency): StreamedResponse
    {
        $path = $this->current->account()->khqrPath($currency);
        abort_unless($path && Storage::disk(Document::DISK)->exists($path), 404);

        return Storage::disk(Document::DISK)->response($path, null, [
            'Cache-Control' => 'private, no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, Currency $currency): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $path = $request->file('file')->store('accounts/'.$this->current->id().'/khqr', Document::DISK);
        abort_if($path === false, 500, 'The file could not be saved.');
        $this->change($currency, $path);

        return back()->with('success', __('messages.saved'));
    }

    public function destroy(Currency $currency): RedirectResponse
    {
        $this->change($currency, null);

        return back()->with('success', __('messages.deleted'));
    }

    private function change(Currency $currency, ?string $path): void
    {
        $account = $this->current->account();
        $old = $account->khqrPath($currency);
        $account->forceFill(['khqr_'.strtolower($currency->value).'_path' => $path])->saveQuietly();
        $account->audit($path ? 'khqr_changed' : 'khqr_removed', [], ['currency' => $currency->value]);

        if ($old) {
            Storage::disk(Document::DISK)->delete($old);
        }
    }
}
