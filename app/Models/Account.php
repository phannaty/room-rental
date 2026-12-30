<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasPublicId;
use App\Support\CurrentAccount;
use App\Support\Today;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** One landlord business. */
class Account extends Model
{
    use Auditable, HasPublicId;

    /** A new business has no room limit for this many months. */
    public const FREE_MONTHS = 3;

    protected $fillable = ['name', 'phone', 'invoice_currency', 'exchange_rate', 'language', 'reminders'];

    protected $attributes = ['status' => 'active', 'reminders' => false];

    protected $casts = ['invoice_currency' => Currency::class, 'exchange_rate' => 'integer', 'reminders' => 'boolean'];

    public function khqrPath(Currency $currency): ?string
    {
        return $this->{'khqr_'.strtolower($currency->value).'_path'};
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public static function freeMonthsEnd(): string
    {
        return Carbon::parse(Today::date())->addMonthsNoOverflow(self::FREE_MONTHS)->toDateString();
    }

    /** The last free day, or null when the free months are over. */
    public function freeUntil(): ?string
    {
        return $this->free_until !== null && $this->free_until >= Today::date() ? $this->free_until : null;
    }

    /** How many rooms the business can have today. Null means no limit. */
    public function roomLimit(): ?int
    {
        return $this->freeUntil() === null ? $this->plan->room_limit : null;
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** Create a business on the free plan, with the free months and this user as its owner. */
    public static function open(User $owner, string $name, Currency $currency = Currency::USD): self
    {
        return DB::transaction(function () use ($owner, $name, $currency) {
            $account = new self([
                'name' => $name,
                'phone' => $owner->phone,
                'invoice_currency' => $currency,
                'language' => $owner->language,
            ]);
            $account->plan()->associate(Plan::free());
            $account->free_until = self::freeMonthsEnd();

            // The audit log needs an account, which only exists after saving.
            $account->saveQuietly();

            app(CurrentAccount::class)->run($account, function () use ($account, $owner) {
                $account->audit('created', [], $account->auditValues($account->getAttributes()));
                $account->memberships()->create([
                    'user_id' => $owner->id,
                    'role' => Role::Owner,
                    'status' => MembershipStatus::Active,
                ]);
            });

            return $account;
        });
    }

    protected function auditFields(): array
    {
        return ['name', 'phone', 'language', 'invoice_currency', 'exchange_rate', 'reminders'];
    }

    protected function auditLabel(): string
    {
        return $this->name;
    }
}
