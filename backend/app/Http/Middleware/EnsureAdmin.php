<?php

namespace App\Http\Middleware;

use App\Support\FlutterHelper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isAdmin()) {
            return FlutterHelper::error('Forbidden: Admin access required', 403);
        }

        return $next($request);
    }
}
