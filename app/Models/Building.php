<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\MeterType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use App\Support\CurrentAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Building extends Model
{
    use Auditable, BelongsToAccount, HasPublicId;

    protected $fillable = ['name', 'address', 'billing_day', 'due_days', 'electricity_price', 'electricity_currency', 'water_price', 'water_currency'];

    protected $attributes = ['electricity_currency' => 'KHR', 'water_currency' => 'KHR'];

    protected $casts = [
        'billing_day' => 'integer', 'due_days' => 'integer',
        'electricity_price' => 'integer', 'electricity_currency' => Currency::class,
        'water_price' => 'integer', 'water_currency' => Currency::class,
    ];

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /** Only what is billed by meter, for example ['water' => ['amount' => 2000, 'currency' => KHR]]. */
    public function meterPrices(): array
    {
        $prices = [];
        foreach (MeterType::cases() as $type) {
            if ($this->{$type->value.'_price'} !== null) {
                $prices[$type->value] = ['amount' => $this->{$type->value.'_price'}, 'currency' => $this->{$type->value.'_currency'}];
            }
        }

        return $prices;
    }

    /** Caretakers who look after this building. */
    public function caretakers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'building_users')->withPivot('account_id')->withTimestamps();
    }

    /** Owners and managers see every building; caretakers only their own. No membership, no buildings. */
    public function scopeVisible(Builder $query): void
    {
        $membership = app(CurrentAccount::class)->membership();

        if ($membership?->canManageProperty()) {
            return;
        }

        $query->whereHas('caretakers', fn (Builder $users) => $users->whereKey($membership?->user_id ?? 0));
    }

    /** Opening a link to a building you may not see gives "not found". */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->visible();
    }

    protected function auditFields(): array
    {
        return ['name', 'address', 'billing_day', 'due_days'];
    }

    protected function auditMoney(): array
    {
        return ['electricity_price' => 'electricity_currency', 'water_price' => 'water_currency'];
    }

    protected function auditLabel(): string
    {
        return $this->name;
    }
}
