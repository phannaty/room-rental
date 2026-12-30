<?php

namespace App\Models;

use App\Enums\MeterType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Whether a room's meter is on the invoice, from a date. If not, the renter pays EDC or the water company directly.
 * Rows are only added, with Room::changeMeter(). A newer row replaces older ones from its date on.
 */
class RoomMeter extends Model
{
    use Auditable, BelongsToAccount, HasPublicId;

    protected $fillable = ['type', 'is_billed', 'starts_on', 'created_by'];

    protected $casts = ['type' => MeterType::class, 'is_billed' => 'boolean'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Room meters cannot be changed. Add a new one.'));
        static::deleting(fn () => throw new LogicException('Room meters cannot be deleted. Add a new one.'));
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    protected function auditFields(): array
    {
        return ['type', 'is_billed', 'starts_on'];
    }

    protected function auditLabel(): string
    {
        return $this->room->title();
    }
}
