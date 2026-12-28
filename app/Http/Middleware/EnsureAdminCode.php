<?php

namespace App\Http\Middleware;

use App\Support\AdminCode;
use Closure;
use Illuminate\Http\Request;

/** Admin pages open only after the code from Telegram. */
class EnsureAdminCode
{
    public function handle(Request $request, Closure $next)
    {
        return AdminCode::passed($request) ? $next($request) : redirect()->route('admin.code');
    }
}
