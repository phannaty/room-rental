<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A person who logs in. One login can join several businesses. */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected $fillable = ['name', 'phone', 'password', 'language', 'must_change_password', 'morning_message'];

    protected $hidden = ['password', 'remember_token', 'telegram_chat_id', 'telegram_code'];

    protected $attributes = ['is_admin' => false, 'telegram_chat_id' => null, 'telegram_code' => null, 'telegram_code_expires_at' => null, 'morning_message' => true];

    // is_admin is not fillable: only the user:admin command sets it.
    protected $casts = ['password' => 'hashed', 'is_admin' => 'boolean', 'telegram_code_expires_at' => 'datetime', 'must_change_password' => 'boolean', 'morning_message' => 'boolean'];

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** Every other device is signed out. A temporary password must be changed at the next login. */
    public function changePassword(string $password, bool $temporary = false, ?string $keepSession = null): void
    {
        $this->forceFill([
            'password' => $password, 'must_change_password' => $temporary, 'remember_token' => Str::random(60),
        ])->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $this->id)
                ->when($keepSession, fn ($sessions) => $sessions->where('id', '!=', $keepSession))->delete();
        }
    }

    /** Works as owner or manager somewhere, so the morning message is for them. */
    public function managesBusiness(): bool
    {
        return $this->openMemberships()->contains(fn (Membership $membership) => $membership->canManageProperty());
    }

    /** Forgot-password codes and the morning message go to this chat. For admins, their login codes. */
    public function connectTelegram(string $chat): void
    {
        $this->forceFill(['telegram_chat_id' => $chat, 'telegram_code' => null, 'telegram_code_expires_at' => null])->save();
    }

    public function disconnectTelegram(): void
    {
        $this->forceFill(['telegram_chat_id' => null, 'telegram_code' => null, 'telegram_code_expires_at' => null])->save();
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
