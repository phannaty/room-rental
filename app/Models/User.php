<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** A person who logs in. One login can join several businesses. */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected $fillable = ['name', 'phone', 'password', 'language', 'must_change_password'];

    protected $hidden = ['password', 'remember_token', 'telegram_chat_id', 'telegram_code'];

    protected $attributes = ['is_admin' => false];

    // is_admin is not fillable: only the user:admin command sets it.
    protected $casts = ['password' => 'hashed', 'is_admin' => 'boolean', 'telegram_code_expires_at' => 'datetime', 'must_change_password' => 'boolean'];

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** One free business for each person. Suspended ones count too. Working for somebody else does not. */
    public function ownsFreeBusiness(): bool
    {
        return $this->memberships()
            ->where('role', Role::Owner)->where('status', MembershipStatus::Active)
            ->whereHas('account.plan', fn ($plan) => $plan->where('code', 'free'))
            ->exists();
    }

    /** Memberships this user can work in right now, oldest first. */
    public function openMemberships(): Collection
    {
        return $this->memberships()
            ->where('status', MembershipStatus::Active)
            ->whereRelation('account', 'status', 'active')
            ->with('account.plan')
            ->orderBy('id')
            ->get();
    }
}
