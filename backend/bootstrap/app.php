<?php

declare(strict_types=1);

use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Http\ApiResponder;
use App\Shared\Http\Middleware\AttachRequestId;
use App\Shared\Http\Middleware\EnforceIdempotency;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->prependToGroup('api', AttachRequestId::class);
        $middleware->alias([
            'idempotent' => EnforceIdempotency::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $isApi = static fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        $exceptions->render(static function (FinoraDomainException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            return ApiResponder::error($e->errorCode, $e->getMessage(), $e->httpStatus, $e->details);
        });

        $exceptions->render(static function (ValidationException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            return ApiResponder::error(
                ErrorCode::VALIDATION_FAILED,
                $e->getMessage(),
                $e->status,
                $e->errors(),
            );
        });

        $exceptions->render(static function (AuthenticationException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            return ApiResponder::error(
                ErrorCode::UNAUTHENTICATED,
                'Authentication is required to access this resource.',
                401,
            );
        });

        $exceptions->render(static function (AuthorizationException|AccessDeniedHttpException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            return ApiResponder::error(
                ErrorCode::FORBIDDEN,
                'You are not authorized to perform this action.',
                403,
            );
        });

        $exceptions->render(static function (ModelNotFoundException|NotFoundHttpException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            return ApiResponder::error(
                ErrorCode::NOT_FOUND,
                'The requested resource was not found.',
                404,
            );
        });

        $exceptions->render(static function (ThrottleRequestsException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            $headers = [];
            foreach ($e->getHeaders() as $key => $value) {
                $headers[(string) $key] = is_array($value) ? implode(', ', $value) : (string) $value;
            }

            return ApiResponder::error(
                ErrorCode::RATE_LIMIT_EXCEEDED,
                'Too many requests. Please retry after the cooldown period.',
                429,
                [],
                $headers,
            );
        });

        $exceptions->render(static function (MethodNotAllowedHttpException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            $headers = [];
            foreach ($e->getHeaders() as $key => $value) {
                $headers[(string) $key] = is_array($value) ? implode(', ', $value) : (string) $value;
            }

            return ApiResponder::error(
                'METHOD_NOT_ALLOWED',
                'The requested HTTP method is not allowed for this endpoint.',
                405,
                [],
                $headers,
            );
        });

        $exceptions->render(static function (Throwable $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            $message = (bool) config('app.debug')
                ? $e->getMessage()
                : 'An unexpected server error occurred.';

            return ApiResponder::error(ErrorCode::INTERNAL_ERROR, $message, 500);
        });
    })->create();
