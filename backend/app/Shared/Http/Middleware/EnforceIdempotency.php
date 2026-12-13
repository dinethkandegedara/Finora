<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use App\Shared\Services\DistributedLockService;
use App\Shared\Services\IdempotencyService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceIdempotency
{
    public function __construct(
        private readonly IdempotencyService $idempotencyService,
        private readonly DistributedLockService $lockService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $rawKey = $request->header('Idempotency-Key');

        if (! is_string($rawKey) || trim($rawKey) === '') {
            return $next($request);
        }

        $key = trim($rawKey);
        if (preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $key) !== 1) {
            return ApiResponder::error(
                ErrorCode::VALIDATION_FAILED,
                'Invalid Idempotency-Key header format.',
                422,
                ['Idempotency-Key' => ['Idempotency-Key must be 1–128 alphanumeric or ._:- characters.']],
            );
        }

        /** @var User|null $user */
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        $endpointHash = $this->idempotencyService->hashEndpoint($request);
        $payloadHash = $this->idempotencyService->hashPayload($request);
        $lockKey = sprintf('idempotency:%d:%s', $user->id, sha1($key.'|'.$endpointHash));

        /** @var Response $response */
        $response = $this->lockService->run($lockKey, function () use (
            $user,
            $key,
            $endpointHash,
            $payloadHash,
            $request,
            $next,
        ): Response {
            $existing = $this->idempotencyService->findActive($user->id, $key, $endpointHash);

            if ($existing !== null) {
                if (! hash_equals($existing->request_payload_hash, $payloadHash)) {
                    return ApiResponder::error(
                        ErrorCode::DUPLICATE_IDEMPOTENCY_CONFLICT,
                        'This Idempotency-Key was already used with a different request payload.',
                        409,
                    );
                }

                return response($existing->response_body, $existing->response_status, [
                    'Content-Type' => 'application/json',
                    'X-Idempotent-Replay' => 'true',
                ]);
            }

            /** @var Response $freshResponse */
            $freshResponse = $next($request);
            $status = $freshResponse->getStatusCode();

            if ($status >= 200 && $status < 300) {
                $this->idempotencyService->store(
                    userId: $user->id,
                    key: $key,
                    endpointHash: $endpointHash,
                    payloadHash: $payloadHash,
                    status: $status,
                    body: (string) $freshResponse->getContent(),
                );
            }

            return $freshResponse;
        }, 10, 5);

        return $response;
    }
}
