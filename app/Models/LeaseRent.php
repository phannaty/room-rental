<?php

namespace App\Models;

use App\Enums\Currency;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\Voidable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rent history. Each row applies from starts_on until the next row. */
class LeaseRent extends Model
{
    use Auditable, BelongsToAccount, HasPublicId, Voidable;

    protected $fillable = ['amount', 'starts_on', 'created_by'];

    protected $casts = ['amount' => 'integer', 'voided_at' => 'datetime'];

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    protected function auditFields(): array
    {
        return ['starts_on'];
    }

    protected function auditMoney(): array
    {
        return ['amount' => 'currency'];
    }

    protected function auditCurrency(array $attributes, string $column): Currency
    {
        return $this->lease->currency;
    }

    protected function auditLabel(): string
    {
        return $this->lease->title();
    }
}
