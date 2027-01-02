<?php

namespace App\Http\Middleware;

use App\Support\Helper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isAdmin()) {
            return Helper::error('Forbidden: Admin access required', 403, [], Helper::language($request));
        }

        return $next($request);
    }
}
