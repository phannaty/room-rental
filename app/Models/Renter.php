<?php

namespace App\Models;

use App\Enums\IdType;
use App\Enums\LeaseStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use App\Support\CurrentAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A person who rents or lives in a room. */
class Renter extends Model
{
    use Auditable, BelongsToAccount, HasPublicId {
        Auditable::auditValues as private plainAuditValues;
    }

    protected $fillable = ['name', 'phone', 'nationality', 'id_type', 'id_number'];

    protected $hidden = ['id_number', 'telegram_chat_id', 'telegram_code'];

    protected $casts = ['id_type' => IdType::class, 'id_number' => 'encrypted', 'telegram_code_expires_at' => 'datetime'];

    public function occupancies(): HasMany
    {
        return $this->hasMany(LeaseOccupant::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function connectTelegram(string $chat): void
    {
        $this->forceFill(['telegram_chat_id' => $chat, 'telegram_code' => null, 'telegram_code_expires_at' => null])->saveQuietly();
        $this->audit('telegram_connected');
    }

    public function disconnectTelegram(): void
    {
        $this->forceFill(['telegram_chat_id' => null, 'telegram_code' => null, 'telegram_code_expires_at' => null])->saveQuietly();
        $this->audit('telegram_disconnected');
    }

    /** Caretakers see only the people living in their buildings now. */
    public function scopeVisible(Builder $query): void
    {
        if (app(CurrentAccount::class)->membership()?->canManageProperty()) {
            return;
        }

        $query->whereHas('occupancies', fn (Builder $occupancy) => $occupancy
            ->whereNull('moved_out')
            ->whereHas('lease', fn (Builder $lease) => $lease->where('status', LeaseStatus::Active)->visible()));
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->visible();
    }

    protected function auditFields(): array
    {
        return ['name', 'phone', 'nationality', 'id_type', 'id_number'];
    }

    /** The log says that the ID number changed, never what it is. */
    protected function auditValues(array $attributes, ?array $only = null): array
    {
        $values = $this->plainAuditValues($attributes, $only);

        if (isset($values['id_number'])) {
            $values['id_number'] = '•••';
        }

        return $values;
    }

    protected function auditLabel(): string
    {
        return $this->name;
    }
}
