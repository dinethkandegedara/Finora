<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Http\Controllers;

use App\Domains\Expenses\Services\ExpenseAnalyticsService;
use App\Domains\Identity\Models\User;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpenseAnalyticsController
{
    public function __construct(
        private readonly ExpenseAnalyticsService $analyticsService,
    ) {}

    public function analytics(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $dateFrom = is_string($request->query('date_from')) ? $request->query('date_from') : null;
        $dateTo = is_string($request->query('date_to')) ? $request->query('date_to') : null;

        return ApiResponder::ok($this->analyticsService->analyze($user, $dateFrom, $dateTo));
    }
}
