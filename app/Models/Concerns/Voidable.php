<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/** For money rows. They are never changed or deleted, only voided with a reason. */
trait Voidable
{
    protected static function bootVoidable(): void
    {
        static::updating(fn () => throw new LogicException('Money rows cannot be changed. Void it and add a new one.'));
        static::deleting(fn () => throw new LogicException('Money rows cannot be deleted. Void it.'));
    }

    public function scopeValid(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('voided_at'));
    }

    public function void(string $reason): void
    {
        if ($this->voided_at !== null) {
            throw new LogicException('This row is already voided.');
        }

        $this->forceFill(['voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => $reason])->saveQuietly();
        $this->audit('voided', $this->auditValues($this->getAttributes()), ['void_reason' => $reason]);
    }
}
