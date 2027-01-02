<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\EnsureAdmin;
use App\Support\Helper;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Never redirect guests to a login page; API requests should get a JSON 401.
        $middleware->redirectGuestsTo(fn () => null);

        $middleware->alias([
            'admin' => EnsureAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return Helper::error('Unauthenticated', 401, [], Helper::language($request));
        });

        $exceptions->render(function (ApiException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return Helper::error($e->getMessage(), $e->status, $e->errors, Helper::language($request));
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return Helper::error($e->getMessage(), 422, $e->errors(), Helper::language($request));
        });

        $exceptions->render(function (QueryException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $message = strtolower($e->getMessage());
            $isConstraint = in_array((string) $e->getCode(), ['23000', '23505', '19'], true)
                || str_contains($message, 'unique')
                || str_contains($message, 'constraint');

            if ($isConstraint) {
                return Helper::error('Database constraint violation', 409, [], Helper::language($request));
            }

            report($e);

            return Helper::error('Database error', 500, [], Helper::language($request));
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $status = $e->getStatusCode();
            $message = $e->getMessage() !== '' ? $e->getMessage() : (match ($status) {
                404 => 'Not Found',
                405 => 'Method Not Allowed',
                default => 'HTTP error',
            });

            return Helper::error($message, $status, [], Helper::language($request));
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            if ($e instanceof ApiException
                || $e instanceof ValidationException
                || $e instanceof QueryException
                || $e instanceof HttpExceptionInterface) {
                return null;
            }

            report($e);

            return Helper::error('Server error', 500, [], Helper::language($request));
        });
    })->create();
