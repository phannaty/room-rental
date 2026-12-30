<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\MeterType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use App\Support\CurrentAccount;
use App\Support\Today;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Building extends Model
{
    use Auditable, BelongsToAccount, HasPublicId;

    protected $fillable = ['name', 'address', 'billing_day', 'due_days'];

    protected $casts = [
        'billing_day' => 'integer', 'due_days' => 'integer',
    ];

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(MeterPrice::class);
    }

    /** What is billed by meter on a date, for example ['water' => ['amount' => 2000, 'currency' => KHR]]. */
    public function meterPrices(string $date): array
    {
        $prices = [];
        foreach (MeterType::cases() as $type) {
            $price = $this->prices
                ->filter(fn (MeterPrice $price) => $price->type === $type && ($price->starts_on === null || $price->starts_on <= $date))
                ->sortBy('id')->last();

            if ($price?->amount !== null) {
                $prices[$type->value] = ['amount' => $price->amount, 'currency' => $price->currency];
            }
        }

        return $prices;
    }

    /** The newest price. It may start in the future. */
    public function lastPrice(MeterType $type): ?MeterPrice
    {
        return $this->prices->where('type', $type)->sortBy('id')->last();
    }

    /** Meters to read: billed today, or from a later date. */
    public function meterTypes(): array
    {
        $today = $this->meterPrices(Today::date());

        return collect(MeterType::cases())
            ->filter(fn (MeterType $type) => isset($today[$type->value]) || $this->lastPrice($type)?->amount !== null)
            ->map(fn (MeterType $type) => $type->value)->values()->all();
    }

    /** Add a price from a date on. No date means from the beginning. Nothing happens when it is the same. */
    public function changePrice(MeterType $type, ?int $amount, Currency $currency, ?string $from = null): void
    {
        $last = $this->lastPrice($type);

        if ($last?->amount === $amount && ($amount === null || $last->currency === $currency)) {
            return;
        }

        $this->prices()->create(['type' => $type, 'amount' => $amount, 'currency' => $currency, 'starts_on' => $from, 'created_by' => auth()->id()]);
        $this->unsetRelation('prices');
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

    protected function auditLabel(): string
    {
        return $this->name;
    }
}
