<?php

namespace App\Http\Controllers;

use App\Enums\DocumentKind;
use App\Models\Document;
use App\Models\Lease;
use App\Models\Renter;
use App\Support\CurrentAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** ID photos and contracts. Owners and managers only, and every opening is logged. */
class DocumentController extends Controller
{
    public function __construct(private CurrentAccount $current) {}

    public function storeForRenter(Request $request, Renter $renter): RedirectResponse
    {
        return $this->store($request, $renter, DocumentKind::IdPhoto);
    }

    public function storeForLease(Request $request, Lease $lease): RedirectResponse
    {
        return $this->store($request, $lease, DocumentKind::Contract);
    }

    public function show(Document $document): StreamedResponse
    {
        $disk = Storage::disk(Document::DISK);
        abort_unless($disk->exists($document->private_path), 404);
        $document->audit('opened');

        $name = $document->kind->value.'.'.pathinfo($document->private_path, PATHINFO_EXTENSION);

        return $disk->response($document->private_path, $name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Document $document): RedirectResponse
    {
        // A signed agreement is proof, so only an owner can remove it.
        abort_if($document->kind === DocumentKind::Contract && ! $this->current->membership()->isOwner(), 403);
        $document->delete();
        Storage::disk(Document::DISK)->delete($document->private_path);

        return back()->with('success', __('messages.deleted'));
    }

    public static function toArray(Document $document): array
    {
        return ['id' => $document->ulid, 'kind' => $document->kind, 'at' => $document->created_at->toIso8601String()];
    }

    private function store(Request $request, Renter|Lease $owner, DocumentKind $kind): RedirectResponse
    {
        // "mimes" reads the file itself, not the name it was given.
        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']]);
        $path = $request->file('file')->store('accounts/'.$this->current->id().'/documents', Document::DISK);
        abort_if($path === false, 500, 'The file could not be saved.');

        try {
            $owner->documents()->create(['kind' => $kind, 'private_path' => $path, 'uploaded_by' => $request->user()->id]);
        } catch (Throwable $error) {
            Storage::disk(Document::DISK)->delete($path);
            throw $error;
        }

        return back()->with('success', __('messages.saved'));
    }
}
