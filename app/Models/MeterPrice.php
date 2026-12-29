<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\MeterType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A building's price for one meter, from a date. No amount means it is not billed by meter.
 * Rows are only added, with Building::changePrice(). A newer row replaces older ones from its date on.
 */
class MeterPrice extends Model
{
    use Auditable, BelongsToAccount, HasPublicId;

    protected $fillable = ['type', 'amount', 'currency', 'starts_on', 'created_by'];

    protected $casts = ['type' => MeterType::class, 'amount' => 'integer', 'currency' => Currency::class];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Prices cannot be changed. Add a new one.'));
        static::deleting(fn () => throw new LogicException('Prices cannot be deleted. Add a new one.'));
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    protected function auditFields(): array
    {
        return ['type', 'starts_on'];
    }

    protected function auditMoney(): array
    {
        return ['amount' => 'currency'];
    }

    protected function auditLabel(): string
    {
        return $this->building->name;
    }
}
