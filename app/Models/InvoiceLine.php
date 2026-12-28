<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\LineType;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Not in the activity log: lines never change, and the invoice itself is logged. */
class InvoiceLine extends Model
{
    use BelongsToAccount, HasPublicId;

    protected $fillable = [
        'meter_reading_id', 'type', 'name', 'quantity', 'unit_price', 'days', 'days_in_month', 'meter_from', 'meter_to', 'amount', 'currency',
    ];

    protected $casts = [
        'type' => LineType::class, 'currency' => Currency::class,
        'quantity' => 'integer', 'unit_price' => 'integer', 'amount' => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Invoice lines cannot be changed. Void the invoice.'));
        static::deleting(fn () => throw new LogicException('Invoice lines cannot be deleted. Void the invoice.'));
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
