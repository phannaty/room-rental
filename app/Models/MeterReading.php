<?php

namespace App\Models;

use App\Enums\MeterType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\Voidable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What the meter showed on a day. Order them by read_on, then id. */
class MeterReading extends Model
{
    use Auditable, BelongsToAccount, HasPublicId, Voidable;

    protected $fillable = ['type', 'value', 'read_on', 'is_start', 'created_by'];

    protected $casts = ['type' => MeterType::class, 'value' => 'integer', 'is_start' => 'boolean', 'voided_at' => 'datetime'];

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    protected function auditFields(): array
    {
        return ['type', 'value', 'read_on'];
    }

    protected function auditLabel(): string
    {
        return $this->lease->title();
    }
}
