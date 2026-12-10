<?php

declare(strict_types=1);

namespace App\Shared\Http;

use App\Shared\Enums\ErrorCode;
use App\Shared\Http\Middleware\AttachRequestId;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class ApiResponder
{
    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string>  $headers
     */
    public static function ok(
        mixed $data = null,
        array $meta = [],
        int $status = 200,
        array $headers = [],
    ): JsonResponse {
        $requestId = self::requestId();

        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => array_merge($meta, ['request_id' => $requestId]),
        ], $status, array_merge([AttachRequestId::HEADER_NAME => $requestId], $headers));
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function created(mixed $data = null, array $meta = []): JsonResponse
    {
        return self::ok($data, $meta, 201);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function accepted(mixed $data = null, array $meta = []): JsonResponse
    {
        return self::ok($data, $meta, 202);
    }

    /**
     * @template TItem
     *
     * @param  LengthAwarePaginator<int, TItem>  $paginator
     * @param  class-string<JsonResource>|null  $resourceClass
     * @param  array<string, mixed>  $meta
     */
    public static function paginated(
        LengthAwarePaginator $paginator,
        ?string $resourceClass = null,
        array $meta = [],
    ): JsonResponse {
        $requestId = self::requestId();
        $items = $resourceClass !== null
            ? $resourceClass::collection($paginator->items())->resolve()
            : $paginator->items();

        return response()->json([
            'success' => true,
            'data' => $items,
            'meta' => array_merge($meta, [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'request_id' => $requestId,
            ]),
            'links' => [
                'next' => $paginator->nextPageUrl(),
                'prev' => $paginator->previousPageUrl(),
            ],
        ], 200, [AttachRequestId::HEADER_NAME => $requestId]);
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, string>  $headers
     */
    public static function error(
        ErrorCode|string $code,
        string $message,
        int $status = 400,
        array $details = [],
        array $headers = [],
    ): JsonResponse {
        $requestId = self::requestId();
        $errorCode = $code instanceof ErrorCode ? $code->value : $code;

        return response()->json([
            'success' => false,
            'error' => [
                'code' => $errorCode,
                'message' => $message,
                'details' => $details,
            ],
            'meta' => [
                'request_id' => $requestId,
            ],
        ], $status, array_merge([AttachRequestId::HEADER_NAME => $requestId], $headers));
    }

    private static function requestId(): string
    {
        $request = app()->bound('request') ? app('request') : null;

        if ($request instanceof Request) {
            $existing = $request->attributes->get(AttachRequestId::ATTRIBUTE_NAME);

            if (is_string($existing) && $existing !== '') {
                return $existing;
            }

            $generated = (string) Str::uuid();
            $request->attributes->set(AttachRequestId::ATTRIBUTE_NAME, $generated);

            return $generated;
        }

        return (string) Str::uuid();
    }
}
