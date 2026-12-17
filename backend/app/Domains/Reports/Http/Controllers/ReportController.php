<?php

declare(strict_types=1);

namespace App\Domains\Reports\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Reports\Services\CashFlowAndNetWorthReportService;
use App\Domains\Reports\Services\ComparativeAnalyticsService;
use App\Domains\Reports\Services\FinancialRatiosEngineService;
use App\Domains\Reports\Services\IncomeExpenseReportService;
use App\Domains\Reports\Services\PortfolioReportsService;
use App\Domains\Reports\Services\ReportFilterResolver;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportFilterResolver $filterResolver,
        private readonly IncomeExpenseReportService $incomeExpenseService,
        private readonly CashFlowAndNetWorthReportService $cashFlowNetWorthService,
        private readonly PortfolioReportsService $portfolioReportsService,
        private readonly ComparativeAnalyticsService $comparativeAnalyticsService,
        private readonly FinancialRatiosEngineService $ratiosEngineService,
    ) {}

    public function incomeStatement(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $this->filterResolver->resolve($user, $request->query());

        return response()->json([
            'data' => $this->incomeExpenseService->incomeStatement($user, $filter),
        ]);
    }

    public function expenseBreakdown(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $this->filterResolver->resolve($user, $request->query());

        return response()->json([
            'data' => $this->incomeExpenseService->expenseBreakdown($user, $filter),
        ]);
    }

    public function cashFlowStatement(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $this->filterResolver->resolve($user, $request->query());

        return response()->json([
            'data' => $this->cashFlowNetWorthService->cashFlowStatement($user, $filter),
        ]);
    }

    public function netWorthStatement(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $this->filterResolver->resolve($user, $request->query());

        return response()->json([
            'data' => $this->cashFlowNetWorthService->netWorthStatement($user, $filter),
        ]);
    }

    public function debtReport(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $this->filterResolver->resolve($user, $request->query());

        return response()->json([
            'data' => $this->portfolioReportsService->debtReport($user, $filter),
        ]);
    }

    public function assetReport(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $this->filterResolver->resolve($user, $request->query());

        return response()->json([
            'data' => $this->portfolioReportsService->assetReport($user, $filter),
        ]);
    }

    public function budgetPerformance(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $this->filterResolver->resolve($user, $request->query());

        return response()->json([
            'data' => $this->portfolioReportsService->budgetPerformance($user, $filter),
        ]);
    }

    public function goalProgress(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $this->filterResolver->resolve($user, $request->query());

        return response()->json([
            'data' => $this->portfolioReportsService->goalProgress($user, $filter),
        ]);
    }

    public function comparativeTrends(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $this->filterResolver->resolve($user, $request->query());

        return response()->json([
            'data' => $this->comparativeAnalyticsService->comparativeTrends($user, $filter),
        ]);
    }

    public function recurringObligations(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $this->filterResolver->resolve($user, $request->query());

        return response()->json([
            'data' => $this->comparativeAnalyticsService->recurringObligations($user, $filter),
        ]);
    }

    public function activityProfitability(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $this->filterResolver->resolve($user, $request->query());

        return response()->json([
            'data' => $this->comparativeAnalyticsService->activityProfitability($user, $filter),
        ]);
    }

    public function financialRatios(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $this->filterResolver->resolve($user, $request->query());

        return response()->json([
            'data' => $this->ratiosEngineService->compute($user, $filter),
        ]);
    }
}
