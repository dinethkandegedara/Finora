<?php

declare(strict_types=1);

namespace App\Domains\Income\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Income\Services\IncomeAnalyticsService;
use App\Domains\Income\Services\IncomeForecastingService;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IncomeAnalyticsController
{
    public function __construct(
        private readonly IncomeForecastingService $forecastingService,
        private readonly IncomeAnalyticsService $analyticsService,
    ) {}

    public function forecast(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $months = (int) $request->query('months', '6');

        return ApiResponder::ok($this->forecastingService->forecast($user, $months));
    }

    public function analytics(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $dateFrom = is_string($request->query('date_from')) ? $request->query('date_from') : null;
        $dateTo = is_string($request->query('date_to')) ? $request->query('date_to') : null;

        return ApiResponder::ok($this->analyticsService->analytics($user, $dateFrom, $dateTo));
    }
}
