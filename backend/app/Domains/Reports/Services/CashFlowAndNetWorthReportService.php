<?php

declare(strict_types=1);

namespace App\Domains\Reports\Services;

use App\Domains\Assets\Models\NetWorthSnapshot;
use App\Domains\Assets\Services\NetWorthEngineService;
use App\Domains\Identity\Models\User;
use App\Domains\Reports\DTOs\ReportFilterDto;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class CashFlowAndNetWorthReportService
{
    public function __construct(
        private readonly NetWorthEngineService $netWorthEngine,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function cashFlowStatement(User $user, ReportFilterDto $filter): array
    {
        $txns = Transaction::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('status', TransactionStatus::POSTED->value)
            ->whereDate('transaction_date', '>=', $filter->dateFrom->format('Y-m-d'))
            ->whereDate('transaction_date', '<=', $filter->dateTo->format('Y-m-d'))
            ->get();

        $operatingIn = BigDecimal::zero();
        $operatingOut = BigDecimal::zero();
        $investingIn = BigDecimal::zero();
        $investingOut = BigDecimal::zero();
        $financingIn = BigDecimal::zero();
        $financingOut = BigDecimal::zero();

        foreach ($txns as $tx) {
            $amt = BigDecimal::of((string) ($tx->base_currency_amount ?: $tx->amount));
            match ($tx->transaction_type) {
                TransactionType::INCOME, TransactionType::REFUND => $operatingIn = $operatingIn->plus($amt),
                TransactionType::EXPENSE => $operatingOut = $operatingOut->plus($amt),
                TransactionType::ASSET_DISPOSAL, TransactionType::INVESTMENT_SELL => $investingIn = $investingIn->plus($amt),
                TransactionType::ASSET_PURCHASE, TransactionType::INVESTMENT_BUY => $investingOut = $investingOut->plus($amt),
                TransactionType::DEBT_RECEIPT => $financingIn = $financingIn->plus($amt),
                TransactionType::DEBT_REPAYMENT => $financingOut = $financingOut->plus($amt),
                default => null,
            };
        }

        $netOperating = $operatingIn->minus($operatingOut);
        $netInvesting = $investingIn->minus($investingOut);
        $netFinancing = $financingIn->minus($financingOut);
        $netCashChange = $netOperating->plus($netInvesting)->plus($netFinancing);

        return [
            'meta' => $filter->toMetaArray(),
            'operating' => [
                'inflows' => $operatingIn->toScale(2, RoundingMode::HalfUp)->__toString(),
                'outflows' => $operatingOut->toScale(2, RoundingMode::HalfUp)->__toString(),
                'net' => $netOperating->toScale(2, RoundingMode::HalfUp)->__toString(),
            ],
            'investing' => [
                'inflows' => $investingIn->toScale(2, RoundingMode::HalfUp)->__toString(),
                'outflows' => $investingOut->toScale(2, RoundingMode::HalfUp)->__toString(),
                'net' => $netInvesting->toScale(2, RoundingMode::HalfUp)->__toString(),
            ],
            'financing' => [
                'inflows' => $financingIn->toScale(2, RoundingMode::HalfUp)->__toString(),
                'outflows' => $financingOut->toScale(2, RoundingMode::HalfUp)->__toString(),
                'net' => $netFinancing->toScale(2, RoundingMode::HalfUp)->__toString(),
            ],
            'net_cash_change' => $netCashChange->toScale(2, RoundingMode::HalfUp)->__toString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function netWorthStatement(User $user, ReportFilterDto $filter): array
    {
        $live = $this->netWorthEngine->calculateCurrent($user);

        $history = NetWorthSnapshot::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderBy('snapshot_date')
            ->limit(24)
            ->get()
            ->map(static fn (NetWorthSnapshot $s): array => [
                'date' => $s->snapshot_date->format('Y-m-d'),
                'net_worth' => $s->net_worth,
                'liquid_net_worth' => $s->liquid_net_worth,
                'total_assets' => $s->total_assets,
                'total_liabilities' => $s->total_liabilities,
            ])
            ->values()
            ->all();

        return [
            'meta' => $filter->toMetaArray(),
            'current' => $live,
            'history' => $history,
        ];
    }
}
