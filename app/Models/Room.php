<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\LeaseStatus;
use App\Enums\MeterType;
use App\Enums\RoomStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use App\Support\Money;
use App\Support\Today;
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

    public function meterRules(): HasMany
    {
        return $this->hasMany(RoomMeter::class);
    }

    /** What this room pays the landlord by meter on a date: the building's prices, without what it pays directly. */
    public function meterPrices(string $date): array
    {
        return array_filter(
            $this->building->meterPrices($date),
            fn (string $type) => $this->lastMeterRule(MeterType::from($type), $date)->is_billed ?? true,
            ARRAY_FILTER_USE_KEY,
        );
    }

    /** Meters to read: billed today, or from a later date. */
    public function meterTypes(): array
    {
        $today = $this->meterPrices(Today::date());

        return array_values(array_filter(
            $this->building->meterTypes(),
            fn (string $type) => isset($today[$type]) || ($this->lastMeterRule(MeterType::from($type))->is_billed ?? true),
        ));
    }

    /** The newest rule, or the one that applies on a date. Null means the room follows its building. */
    public function lastMeterRule(MeterType $type, ?string $date = null): ?RoomMeter
    {
        return $this->meterRules
            ->filter(fn (RoomMeter $rule) => $rule->type === $type && ($date === null || $rule->starts_on <= $date))
            ->sortBy('id')->last();
    }

    /** Put a meter on the invoice, or take it off, from a date on. Nothing happens when it is the same. */
    public function changeMeter(MeterType $type, bool $isBilled, string $from): void
    {
        if (($this->lastMeterRule($type)->is_billed ?? true) === $isBilled) {
            return;
        }

        $this->meterRules()->create(['type' => $type, 'is_billed' => $isBilled, 'starts_on' => $from, 'created_by' => auth()->id()]);
        $this->load('meterRules');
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
