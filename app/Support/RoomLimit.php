<?php

namespace App\Support;

use App\Enums\RoomStatus;
use App\Models\Account;
use App\Models\Room;
use Illuminate\Validation\ValidationException;

class RoomLimit
{
    /** Retired rooms do not count. */
    public static function used(): int
    {
        return Room::where('status', '!=', RoomStatus::Retired)->count();
    }

    /**
     * Call inside a transaction. Locks the account row, so two people
     * adding rooms at the same moment cannot both pass the check.
     */
    public static function reserve(int $adding, string $field): void
    {
        $account = Account::whereKey(app(CurrentAccount::class)->id())->lockForUpdate()->firstOrFail();
        $limit = $account->plan->room_limit;

        if ($limit !== null && self::used() + $adding > $limit) {
            throw ValidationException::withMessages([
                $field => __('messages.room_limit', ['limit' => $limit, 'left' => max(0, $limit - self::used())]),
            ]);
        }
    }
}
