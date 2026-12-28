<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Staff first log in with a password the owner chose, so they must replace it. */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()->must_change_password) {
            return redirect()->route('profile.edit');
        }

        return $next($request);
    }
}
