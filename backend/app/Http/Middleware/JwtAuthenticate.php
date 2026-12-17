<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Services\Flutter\JwtService;
use App\Support\FlutterHelper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class JwtAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (!$token) {
            return FlutterHelper::error('Authentication token is required', 401);
        }

        try {
            $auth = (new JwtService())->authenticate($token);
        } catch (ApiException $e) {
            return FlutterHelper::error($e->getMessage(), $e->status, $e->errors);
        } catch (\Throwable $e) {
            return FlutterHelper::error('Invalid or expired token', 401);
        }

        $claims = $auth['claims'];

        $request->attributes->set('auth_user', $auth['user']);
        $request->attributes->set('auth_user_id', (int) $claims['user_id']);
        $request->attributes->set('auth_jti', $claims['jti'] ?? null);
        $request->setUserResolver(fn () => $auth['user']);

        return $next($request);
    }
}
