<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasPublicId;
use App\Support\CurrentAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** One landlord business. */
class Account extends Model
{
    use Auditable, HasPublicId;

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

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** Create a business on the free plan, with this user as its owner. */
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
