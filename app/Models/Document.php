<?php

namespace App\Models;

use App\Enums\DocumentKind;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A private file of a renter (ID photo) or a lease (signed contract). */
class Document extends Model
{
    use Auditable, BelongsToAccount, HasPublicId;

    /** Never public, never under /public. */
    public const DISK = 'local';

    protected $fillable = ['kind', 'private_path', 'uploaded_by'];

    protected $hidden = ['private_path'];

    protected $casts = ['kind' => DocumentKind::class];

    public function renter(): BelongsTo
    {
        return $this->belongsTo(Renter::class);
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    protected function auditFields(): array
    {
        return ['kind'];
    }

    protected function auditLabel(): string
    {
        return $this->renter_id ? $this->renter->name : $this->lease->title();
    }
}
