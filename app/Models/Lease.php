<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\LeaseStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use App\Support\CurrentAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One agreement for one room. Roommates share it. Dates are plain "2026-12-31" strings. */
class Lease extends Model
{
    use Auditable, BelongsToAccount, HasPublicId;

    protected $fillable = [
        'starts_on', 'ends_on', 'ended_on', 'rent', 'currency', 'status', 'is_special', 'certified_on', 'rent_locked_until', 'vehicles', 'bills_from',
    ];

    protected $attributes = ['status' => 'draft', 'is_special' => false, 'vehicles' => 0];

    protected $casts = [
        'rent' => 'integer',
        'currency' => Currency::class,
        'status' => LeaseStatus::class,
        'is_special' => 'boolean',
        'vehicles' => 'integer',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function mainRenter(): BelongsTo
    {
        return $this->belongsTo(Renter::class, 'main_renter_id');
    }

    public function occupants(): HasMany
    {
        return $this->hasMany(LeaseOccupant::class);
    }

    public function rents(): HasMany
    {
        return $this->hasMany(LeaseRent::class);
    }

    public function charges(): HasMany
    {
        return $this->hasMany(LeaseCharge::class);
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(DepositEntry::class);
    }

    public function advances(): HasMany
    {
        return $this->hasMany(AdvanceEntry::class);
    }

    public function readings(): HasMany
    {
        return $this->hasMany(MeterReading::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** The last day that is already on an invoice. What is billed cannot change without voiding it. */
    public function billedUntil(): ?string
    {
        // Lists load it together with the leases, as "billed_until".
        return array_key_exists('billed_until', $this->attributes)
            ? $this->attributes['billed_until']
            : $this->invoices()->valid()->max('period_to');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** Caretakers see only running leases in their buildings. */
    public function scopeVisible(Builder $query): void
    {
        if (app(CurrentAccount::class)->membership()?->canManageProperty()) {
            return;
        }

        $query->where('status', LeaseStatus::Active)->whereHas('room', fn (Builder $room) => $room->visible());
    }

    /** Started leases that may still need an invoice: running, or ended with days not billed. */
    public function scopeUnbilled(Builder $query): void
    {
        $query->whereNotNull('bills_from')->where(fn (Builder $either) => $either
            ->where('status', LeaseStatus::Active)
            ->orWhereDoesntHave('invoices', fn (Builder $invoice) => $invoice->valid()->whereColumn('period_to', '>=', 'leases.ended_on')));
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->visible();
    }

    /** Read the row again and hold it until the transaction ends. */
    public function locked(): self
    {
        return static::whereKey($this->id)->lockForUpdate()->firstOrFail();
    }

    /** The rent that applies on a date. Load "rents" first when working with many leases. */
    public function rentOn(string $date): int
    {
        return $this->rents
            ->filter(fn (LeaseRent $rent) => $rent->voided_at === null && $rent->starts_on <= $date)
            ->sortBy('starts_on')->last()?->amount ?? $this->rent;
    }

    /** Deposit money still held, for example ['USD' => 5000]. */
    public function depositBalance(): array
    {
        return $this->balance($this->deposits());
    }

    /** Money paid in advance that is not used yet, for example ['USD' => 5000]. */
    public function advanceBalance(): array
    {
        return $this->balance($this->advances());
    }

    private function balance(HasMany $entries): array
    {
        return $entries->valid()->get()
            ->groupBy(fn (DepositEntry|AdvanceEntry $entry) => $entry->currency->value)
            ->map(fn ($same) => $same->sum(fn (DepositEntry|AdvanceEntry $entry) => $entry->type->sign() * $entry->amount))
            ->all();
    }

    public function title(): string
    {
        return $this->room->title().' · '.$this->mainRenter->name;
    }

    protected function auditFields(): array
    {
        return ['starts_on', 'ends_on', 'ended_on', 'status', 'is_special', 'certified_on', 'rent_locked_until', 'vehicles', 'bills_from'];
    }

    protected function auditMoney(): array
    {
        return ['rent' => 'currency'];
    }

    protected function auditLabel(): string
    {
        return $this->title();
    }
}
