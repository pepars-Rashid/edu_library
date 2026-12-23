<?php

use App\Exceptions\ApiException;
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
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (!$request->is('api/*') && !$request->expectsJson()) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated',
            ], 401, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        });

        $exceptions->render(function (ApiException $e, Request $request) {
            if (!$request->is('api/*') && !$request->expectsJson()) {
                return null;
            }

            $payload = [
                'success' => false,
                'message' => $e->getMessage(),
            ];

            if (!empty($e->errors)) {
                $payload['errors'] = $e->errors;
            }

            return response()->json($payload, $e->status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (!$request->is('api/*') && !$request->expectsJson()) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        });

        $exceptions->render(function (QueryException $e, Request $request) {
            if (!$request->is('api/*') && !$request->expectsJson()) {
                return null;
            }

            $message = strtolower($e->getMessage());
            $isConstraint = in_array((string) $e->getCode(), ['23000', '23505', '19'], true)
                || str_contains($message, 'unique')
                || str_contains($message, 'constraint');

            if ($isConstraint) {
                return response()->json([
                    'success' => false,
                    'message' => 'Database constraint violation',
                ], 409, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Database error',
            ], 500, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (!$request->is('api/*') && !$request->expectsJson()) {
                return null;
            }

            if ($e instanceof ApiException
                || $e instanceof ValidationException
                || $e instanceof QueryException
                || $e instanceof HttpExceptionInterface) {
                return null;
            }

            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Server error',
            ], 500, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        });
    })->create();
