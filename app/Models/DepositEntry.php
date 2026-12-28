<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\DepositType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\Voidable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DepositEntry extends Model
{
    use Auditable, BelongsToAccount, HasPublicId, Voidable;

    protected $fillable = ['type', 'amount', 'currency', 'happened_on', 'note', 'created_by'];

    protected $casts = [
        'type' => DepositType::class,
        'amount' => 'integer',
        'currency' => Currency::class,
        'voided_at' => 'datetime',
    ];

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /** Set when this deduction paid an invoice. */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function auditFields(): array
    {
        return ['type', 'happened_on', 'note'];
    }

    protected function auditMoney(): array
    {
        return ['amount' => 'currency'];
    }

    protected function auditLabel(): string
    {
        return $this->lease->title();
    }
}
