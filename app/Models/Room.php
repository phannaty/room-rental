<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\LeaseStatus;
use App\Enums\RoomStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Room extends Model
{
    use Auditable, BelongsToAccount, HasPublicId {
        Auditable::auditValues as private plainAuditValues;
    }

    protected $fillable = ['number', 'floor', 'default_rent', 'currency', 'status'];

    protected $attributes = ['status' => 'active'];

    protected $casts = [
        'floor' => 'integer',
        'default_rent' => 'integer',
        'currency' => Currency::class,
        'status' => RoomStatus::class,
    ];

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    /** A room with an active lease is occupied. Nothing else decides it. */
    public function activeLease(): HasOne
    {
        return $this->hasOne(Lease::class)->where('status', LeaseStatus::Active);
    }

    public function title(): string
    {
        return $this->building->name.' / '.$this->number;
    }

    public function scopeVisible(Builder $query): void
    {
        $query->whereHas('building', fn (Builder $building) => $building->visible());
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->visible();
    }

    protected function auditFields(): array
    {
        return ['number', 'floor', 'status'];
    }

    /** Log rent as "50.00 USD", so nobody has to know it is stored in cents. */
    protected function auditValues(array $attributes, ?array $only = null): array
    {
        $values = $this->plainAuditValues($attributes, $only);

        if ($only === null || array_intersect(['default_rent', 'currency'], $only)) {
            $currency = Currency::from($attributes['currency']);
            $values['rent'] = Money::toInput((int) $attributes['default_rent'], $currency).' '.$currency->value;
        }

        return $values;
    }

    protected function auditLabel(): string
    {
        return $this->title();
    }
}
