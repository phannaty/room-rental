<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\Voidable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Money received for one invoice. Recording it means that a person has seen the money. */
class Payment extends Model
{
    use Auditable, BelongsToAccount, HasPublicId, Voidable;

    protected $fillable = ['deposit_entry_id', 'method', 'amount', 'currency', 'value', 'paid_on', 'reference', 'created_by'];

    protected $casts = [
        'method' => PaymentMethod::class, 'currency' => Currency::class,
        'amount' => 'integer', 'value' => 'integer', 'voided_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function depositEntry(): BelongsTo
    {
        return $this->belongsTo(DepositEntry::class);
    }

    /** Set when this payment came from money paid in advance. */
    public function advanceEntry(): HasOne
    {
        return $this->hasOne(AdvanceEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function auditFields(): array
    {
        return ['method', 'paid_on', 'reference'];
    }

    protected function auditMoney(): array
    {
        return ['amount' => 'currency'];
    }

    protected function auditLabel(): string
    {
        return $this->invoice->code().' · '.$this->invoice->room_title.' · '.$this->invoice->renter_name;
    }
}
