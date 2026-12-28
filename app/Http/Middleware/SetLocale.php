<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SetLocale
{
    public const LANGUAGES = ['km', 'en'];

    public function handle(Request $request, Closure $next)
    {
        $language = $request->user()?->language ?? $request->session()->get('language');

        if (in_array($language, self::LANGUAGES, true)) {
            app()->setLocale($language);
        }

        return $next($request);
    }
}
