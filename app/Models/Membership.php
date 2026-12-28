<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's place in one business. This model has no automatic account filter,
 * because login must read all of a user's businesses. Always start from
 * $account->memberships() or $user->memberships().
 */
class Membership extends Model
{
    use Auditable, HasPublicId;

    protected $table = 'account_users';

    protected $fillable = ['user_id', 'role', 'status'];

    protected $casts = ['role' => Role::class, 'status' => MembershipStatus::class];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function canManageProperty(): bool
    {
        return in_array($this->role, [Role::Owner, Role::Manager], true);
    }

    public function isOwner(): bool
    {
        return $this->role === Role::Owner;
    }

    public function isCaretaker(): bool
    {
        return $this->role === Role::Caretaker;
    }

    protected function auditFields(): array
    {
        return ['role', 'status'];
    }

    protected function auditLabel(): string
    {
        return $this->user->name;
    }
}
