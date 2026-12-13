<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Middleware;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\SessionManagerService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TrackAndVerifyUserSession
{
    public function __construct(
        private readonly SessionManagerService $sessionManager,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user !== null) {
            if ($this->sessionManager->isCurrentSessionRevoked($request)) {
                Auth::guard('web')->logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                }

                return ApiResponder::error(
                    ErrorCode::UNAUTHENTICATED,
                    'This session has been revoked. Please sign in again.',
                    401,
                );
            }

            $this->sessionManager->touchIfStale($user, $request);
        }

        return $next($request);
    }
}
