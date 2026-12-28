<?php

namespace App\Models\Concerns;

use App\Enums\Currency;
use App\Models\AuditLog;
use App\Support\Money;

/** Records who created, changed or deleted the row. */
trait Auditable
{
    protected static function bootAuditable(): void
    {
        static::created(fn ($model) => $model->audit('created', [], $model->auditValues($model->getAttributes())));

        static::updated(function ($model) {
            $changed = array_keys($model->getChanges());
            $before = $model->auditValues($model->getRawOriginal(), $changed);
            $after = $model->auditValues($model->getAttributes(), $changed);

            if ($after !== []) {
                $model->audit('updated', $before, $after);
            }
        });

        static::deleted(fn ($model) => $model->audit('deleted', $model->auditValues($model->getAttributes()), []));
    }

    /** Fields worth recording. */
    abstract protected function auditFields(): array;

    /** The name people will recognise in the log. */
    abstract protected function auditLabel(): string;

    /** Money column => its currency column. Logged as "50.00 USD", so nobody has to know they are stored in cents. */
    protected function auditMoney(): array
    {
        return [];
    }

    protected function auditCurrency(array $attributes, string $column): Currency
    {
        return Currency::from($attributes[$column]);
    }

    protected function auditValues(array $attributes, ?array $only = null): array
    {
        $fields = $only === null ? $this->auditFields() : array_intersect($this->auditFields(), $only);

        $values = array_intersect_key($attributes, array_flip($fields));

        foreach ($this->auditMoney() as $column => $currencyColumn) {
            if ($only === null || array_intersect([$column, $currencyColumn], $only)) {
                if (($attributes[$column] ?? null) === null) {
                    $values[$column] = null;

                    continue;
                }
                $currency = $this->auditCurrency($attributes, $currencyColumn);
                $values[$column] = Money::toInput((int) $attributes[$column], $currency).' '.$currency->value;
            }
        }

        return $values;
    }

    public function audit(string $action, array $before = [], array $after = []): void
    {
        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => str(class_basename($this))->snake().'.'.$action,
            'record_type' => class_basename($this),
            'record_id' => $this->getKey(),
            'label' => $this->auditLabel(),
            'before' => $before,
            'after' => $after,
        ]);
    }
}
