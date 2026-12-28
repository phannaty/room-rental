<?php

namespace App\Models;

use App\Enums\ChargeBasis;
use App\Enums\Currency;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A fixed monthly charge, such as rubbish or parking. */
class LeaseCharge extends Model
{
    use Auditable, BelongsToAccount, HasPublicId;

    protected $fillable = ['name', 'amount', 'currency', 'basis', 'starts_on', 'stopped_on'];

    protected $casts = ['amount' => 'integer', 'currency' => Currency::class, 'basis' => ChargeBasis::class];

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    protected function auditFields(): array
    {
        return ['name', 'basis', 'starts_on', 'stopped_on'];
    }

    protected function auditMoney(): array
    {
        return ['amount' => 'currency'];
    }

    protected function auditLabel(): string
    {
        return $this->lease->title().' · '.$this->name;
    }
}
