<?php

namespace App\Http\Middleware;

use Closure;
use App\Enums\UserRole;
use Illuminate\Http\Request;

function ensureAdmin(Request $request, Closure $next)
{
    $request->user()->role === UserRole::Admin or abort(403, 'Admin access required');

    return $next($request);
}