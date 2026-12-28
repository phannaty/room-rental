<?php

namespace App\Models\Concerns;

use App\Models\Account;
use App\Support\CurrentAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Put this on every business model. Reads are limited to the current account,
 * new rows get its id, and a row can never move to another account.
 */
trait BelongsToAccount
{
    protected static function bootBelongsToAccount(): void
    {
        static::addGlobalScope('account', function (Builder $query) {
            $query->where($query->qualifyColumn('account_id'), app(CurrentAccount::class)->id());
        });

        static::creating(function ($model) {
            $current = app(CurrentAccount::class)->id();

            if ($model->account_id !== null && (int) $model->account_id !== $current) {
                throw new LogicException('This row belongs to a different account.');
            }

            $model->account_id = $current;
        });

        static::updating(function ($model) {
            if ($model->isDirty('account_id')) {
                throw new LogicException('A row cannot move to another account.');
            }
        });
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
