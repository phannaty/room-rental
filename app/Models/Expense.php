<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\ExpenseType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\Voidable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money the landlord paid. Without a building it is for the whole business. */
class Expense extends Model
{
    use Auditable, BelongsToAccount, HasPublicId, Voidable;

    protected $fillable = ['type', 'amount', 'currency', 'exchange_rate', 'value', 'paid_on', 'note', 'receipt_path', 'created_by'];

    protected $hidden = ['receipt_path'];

    protected $casts = [
        'type' => ExpenseType::class, 'currency' => Currency::class,
        'amount' => 'integer', 'exchange_rate' => 'integer', 'value' => 'integer', 'voided_at' => 'datetime',
    ];

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function auditFields(): array
    {
        return ['type', 'paid_on', 'note'];
    }

    protected function auditMoney(): array
    {
        return ['amount' => 'currency'];
    }

    protected function auditLabel(): string
    {
        return ($this->building ?? $this->account)->name;
    }
}
