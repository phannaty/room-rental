<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\Currency;
use App\Support\Money;
use Illuminate\Http\Request;

trait ReadsMoney
{
    /** Tidy an amount such as "200,000" and return the rules for it. Zero is refused. */
    protected function moneyRules(Request $request, string $field, ?Currency $currency): array
    {
        $request->merge([$field => Money::clean($request->input($field))]);

        return ['required', 'regex:'.Money::pattern($currency), 'not_regex:/^[0.]+$/'];
    }

    protected function moneyMessages(string $field): array
    {
        return array_fill_keys(["$field.regex", "$field.not_regex"], __('messages.amount_invalid'));
    }

    protected function currency(Request $request): ?Currency
    {
        return is_string($request->input('currency')) ? Currency::tryFrom($request->input('currency')) : null;
    }
}
