<?php

namespace App\Models;

use App\Enums\AdvanceType;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\Voidable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rent paid in advance. It is not a deposit: App\Support\Advances uses it for the next invoices. */
class AdvanceEntry extends Model
{
    use Auditable, BelongsToAccount, HasPublicId, Voidable;

    protected $fillable = ['payment_id', 'type', 'method', 'amount', 'currency', 'exchange_rate', 'value', 'happened_on', 'reference', 'note', 'created_by'];

    protected $casts = [
        'type' => AdvanceType::class, 'method' => PaymentMethod::class, 'currency' => Currency::class,
        'amount' => 'integer', 'exchange_rate' => 'integer', 'value' => 'integer', 'voided_at' => 'datetime',
    ];

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function auditFields(): array
    {
        return ['type', 'method', 'happened_on', 'reference', 'note'];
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
