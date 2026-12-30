<?php

namespace App\Models;

use App\Enums\Currency;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\Voidable;
use App\Support\Money;
use App\Support\Today;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Made only by App\Support\InvoiceMaker. It is a copy: later changes to prices or names do not touch it. */
class Invoice extends Model
{
    use Auditable, BelongsToAccount, HasPublicId, Voidable;

    protected $fillable = [
        'number', 'renter_name', 'room_title', 'period_from', 'period_to', 'issued_on', 'due_on', 'exchange_rate',
        'subtotal_usd', 'subtotal_khr', 'total_usd', 'total_khr', 'created_by',
    ];

    protected $casts = [
        'number' => 'integer', 'exchange_rate' => 'integer',
        'subtotal_usd' => 'integer', 'subtotal_khr' => 'integer', 'total_usd' => 'integer', 'total_khr' => 'integer',
        'voided_at' => 'datetime',
    ];

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(InvoiceReminder::class);
    }

    /** Less than 50 riel left is only rounding, so the invoice is paid. In 1/100 riel. */
    private const ROUNDING = 5000;

    /** Load what was paid together with a list of invoices. With a date: only what was paid by that day. */
    public function scopeWithPaid(Builder $query, ?string $by = null): void
    {
        $query->withSum(['payments as paid_value' => fn ($payment) => $payment->valid()->when($by, fn ($paid) => $paid->where('paid_on', '<=', $by))], 'value');
    }

    public function scopeUnpaid(Builder $query, ?string $by = null): void
    {
        $day = $by ? ' and payments.paid_on <= ?' : '';
        $query->whereRaw("invoices.subtotal_usd * invoices.exchange_rate + invoices.subtotal_khr * 100 - (select coalesce(sum(payments.value), 0) from payments where payments.invoice_id = invoices.id and payments.voided_at is null{$day}) >= ?", [...($by ? [$by] : []), self::ROUNDING]);
    }

    /** An amount in 1/100 riel at this invoice's rate: exact for both currencies. */
    public function valueOf(int $amount, Currency $currency): int
    {
        return $currency === Currency::USD ? $amount * $this->exchange_rate : $amount * 100;
    }

    public function paidValue(): int
    {
        return (int) (array_key_exists('paid_value', $this->attributes)
            ? $this->attributes['paid_value']
            : $this->payments()->valid()->sum('value'));
    }

    public function isPaid(): bool
    {
        return $this->leftValue() < self::ROUNDING;
    }

    public function isOverdue(): bool
    {
        return $this->voided_at === null && $this->due_on < Today::date() && ! $this->isPaid();
    }

    /** What is still to pay: either this many cents, or this many riel. */
    public function remaining(): array
    {
        return match (true) {
            $this->isPaid() => ['usd' => 0, 'khr' => 0],
            $this->paidValue() === 0 => ['usd' => $this->total_usd, 'khr' => $this->total_khr],
            default => ['usd' => Money::divide($this->leftValue(), $this->exchange_rate), 'khr' => Money::divide($this->leftValue(), 100 * 100) * 100],
        };
    }

    private function leftValue(): int
    {
        return $this->valueOf($this->subtotal_usd, Currency::USD) + $this->valueOf($this->subtotal_khr, Currency::KHR) - $this->paidValue();
    }

    /** 12 becomes "INV-00012". */
    public function code(): string
    {
        return 'INV-'.str_pad((string) $this->number, 5, '0', STR_PAD_LEFT);
    }

    protected function auditFields(): array
    {
        return ['period_from', 'period_to'];
    }

    protected function auditValues(array $attributes, ?array $only = null): array
    {
        $values = array_intersect_key($attributes, array_flip($this->auditFields()));

        return $only === null ? [...$values, 'total' => number_format($attributes['total_usd'] / 100, 2, '.', '').' USD'] : $values;
    }

    protected function auditLabel(): string
    {
        return $this->code().' · '.$this->room_title.' · '.$this->renter_name;
    }
}
