<?php

declare(strict_types=1);

namespace App\Domains\Income\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Income\Enums\IncomeStabilityType;
use App\Domains\Income\Models\IncomeRecord;
use App\Domains\Transactions\Enums\TransactionStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

class IncomeAnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function analytics(User $user, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $profile = $user->financialProfile;
        $baseCurrency = strtoupper($profile !== null ? $profile->base_currency_code : 'USD');

        $from = $dateFrom !== null && $dateFrom !== '' ? $dateFrom : Carbon::today()->startOfYear()->toDateString();
        $to = $dateTo !== null && $dateTo !== '' ? $dateTo : Carbon::today()->endOfMonth()->toDateString();

        $records = IncomeRecord::query()
            ->withoutTenantScope()
            ->with(['incomeSource', 'deductions'])
            ->where('user_id', $user->id)
            ->whereDate('received_date', '>=', $from)
            ->whereDate('received_date', '<=', $to)
            ->whereHas('transaction', static function ($q): void {
                $q->where('status', TransactionStatus::POSTED->value);
            })
            ->orderBy('received_date')
            ->get();

        $totalGross = BigDecimal::zero()->toScale(4, RoundingMode::HalfEven);
        $totalNet = BigDecimal::zero()->toScale(4, RoundingMode::HalfEven);
        $fixedIncome = BigDecimal::zero()->toScale(4, RoundingMode::HalfEven);
        $variableIncome = BigDecimal::zero()->toScale(4, RoundingMode::HalfEven);

        /** @var array<int, array{income_source_id: int, name: string, income_type: string, stability_type: string, gross: BigDecimal, net: BigDecimal, count: int}> $bySource */
        $bySource = [];
        /** @var array<string, array{income_type: string, gross: BigDecimal, net: BigDecimal, count: int}> $byType */
        $byType = [];
        /** @var array<string, BigDecimal> $byDeductionType */
        $byDeductionType = [];
        /** @var array<string, array{gross: BigDecimal, net: BigDecimal}> $monthly */
        $monthly = [];

        foreach ($records as $rec) {
            $gross = BigDecimal::of($rec->base_gross_amount)->toScale(4, RoundingMode::HalfEven);
            $net = BigDecimal::of($rec->base_net_amount)->toScale(4, RoundingMode::HalfEven);

            $totalGross = $totalGross->plus($gross)->toScale(4, RoundingMode::HalfEven);
            $totalNet = $totalNet->plus($net)->toScale(4, RoundingMode::HalfEven);

            $source = $rec->incomeSource;
            if ($source->stability_type === IncomeStabilityType::FIXED) {
                $fixedIncome = $fixedIncome->plus($net)->toScale(4, RoundingMode::HalfEven);
            } else {
                $variableIncome = $variableIncome->plus($net)->toScale(4, RoundingMode::HalfEven);
            }

            if (! isset($bySource[$source->id])) {
                $bySource[$source->id] = [
                    'income_source_id' => $source->id,
                    'name' => $source->name,
                    'income_type' => $source->income_type->value,
                    'stability_type' => $source->stability_type->value,
                    'gross' => BigDecimal::zero()->toScale(4, RoundingMode::HalfEven),
                    'net' => BigDecimal::zero()->toScale(4, RoundingMode::HalfEven),
                    'count' => 0,
                ];
            }
            $bySource[$source->id]['gross'] = $bySource[$source->id]['gross']->plus($gross)->toScale(4, RoundingMode::HalfEven);
            $bySource[$source->id]['net'] = $bySource[$source->id]['net']->plus($net)->toScale(4, RoundingMode::HalfEven);
            $bySource[$source->id]['count']++;

            $typeKey = $source->income_type->value;
            if (! isset($byType[$typeKey])) {
                $byType[$typeKey] = [
                    'income_type' => $typeKey,
                    'gross' => BigDecimal::zero()->toScale(4, RoundingMode::HalfEven),
                    'net' => BigDecimal::zero()->toScale(4, RoundingMode::HalfEven),
                    'count' => 0,
                ];
            }
            $byType[$typeKey]['gross'] = $byType[$typeKey]['gross']->plus($gross)->toScale(4, RoundingMode::HalfEven);
            $byType[$typeKey]['net'] = $byType[$typeKey]['net']->plus($net)->toScale(4, RoundingMode::HalfEven);
            $byType[$typeKey]['count']++;

            foreach ($rec->deductions as $ded) {
                $dType = $ded->deduction_type->value;
                $byDeductionType[$dType] = ($byDeductionType[$dType] ?? BigDecimal::zero()->toScale(4, RoundingMode::HalfEven))
                    ->plus(BigDecimal::of($ded->base_amount))
                    ->toScale(4, RoundingMode::HalfEven);
            }

            $ym = $rec->received_date->format('Y-m');
            if (! isset($monthly[$ym])) {
                $monthly[$ym] = [
                    'gross' => BigDecimal::zero()->toScale(4, RoundingMode::HalfEven),
                    'net' => BigDecimal::zero()->toScale(4, RoundingMode::HalfEven),
                ];
            }
            $monthly[$ym]['gross'] = $monthly[$ym]['gross']->plus($gross)->toScale(4, RoundingMode::HalfEven);
            $monthly[$ym]['net'] = $monthly[$ym]['net']->plus($net)->toScale(4, RoundingMode::HalfEven);
        }

        // Strict equality: total_gross_base - total_deductions_base === total_net_base
        $totalDeductions = $totalGross->minus($totalNet)->toScale(4, RoundingMode::HalfEven);
        $deductionRatePct = $totalGross->isPositive()
            ? $totalDeductions->dividedBy($totalGross, 6, RoundingMode::HalfEven)->multipliedBy('100')->toScale(2, RoundingMode::HalfEven)->__toString()
            : '0.00';

        $fixedSharePct = $totalNet->isPositive()
            ? $fixedIncome->dividedBy($totalNet, 6, RoundingMode::HalfEven)->multipliedBy('100')->toScale(2, RoundingMode::HalfEven)->__toString()
            : '0.00';

        $bySourceList = [];
        foreach ($bySource as $row) {
            $ded = $row['gross']->minus($row['net'])->toScale(4, RoundingMode::HalfEven);
            $share = $totalNet->isPositive()
                ? $row['net']->dividedBy($totalNet, 6, RoundingMode::HalfEven)->multipliedBy('100')->toScale(2, RoundingMode::HalfEven)->__toString()
                : '0.00';

            $bySourceList[] = [
                'income_source_id' => $row['income_source_id'],
                'name' => $row['name'],
                'income_type' => $row['income_type'],
                'stability_type' => $row['stability_type'],
                'gross_base' => $row['gross']->__toString(),
                'deductions_base' => $ded->__toString(),
                'net_base' => $row['net']->__toString(),
                'share_percent' => $share,
                'record_count' => $row['count'],
            ];
        }
        usort($bySourceList, static fn (array $a, array $b): int => BigDecimal::of($b['net_base'])->compareTo(BigDecimal::of($a['net_base'])));

        $byTypeList = [];
        foreach ($byType as $row) {
            $ded = $row['gross']->minus($row['net'])->toScale(4, RoundingMode::HalfEven);
            $share = $totalNet->isPositive()
                ? $row['net']->dividedBy($totalNet, 6, RoundingMode::HalfEven)->multipliedBy('100')->toScale(2, RoundingMode::HalfEven)->__toString()
                : '0.00';
            $byTypeList[] = [
                'income_type' => $row['income_type'],
                'gross_base' => $row['gross']->__toString(),
                'deductions_base' => $ded->__toString(),
                'net_base' => $row['net']->__toString(),
                'share_percent' => $share,
                'record_count' => $row['count'],
            ];
        }

        $byDeductionList = [];
        foreach ($byDeductionType as $dType => $amt) {
            $share = $totalDeductions->isPositive()
                ? $amt->dividedBy($totalDeductions, 6, RoundingMode::HalfEven)->multipliedBy('100')->toScale(2, RoundingMode::HalfEven)->__toString()
                : '0.00';
            $byDeductionList[] = [
                'deduction_type' => $dType,
                'amount_base' => $amt->__toString(),
                'share_percent' => $share,
            ];
        }
        usort($byDeductionList, static fn (array $a, array $b): int => BigDecimal::of($b['amount_base'])->compareTo(BigDecimal::of($a['amount_base'])));

        ksort($monthly);
        $monthlyTrend = [];
        foreach ($monthly as $ym => $vals) {
            $ded = $vals['gross']->minus($vals['net'])->toScale(4, RoundingMode::HalfEven);
            $monthlyTrend[] = [
                'month' => $ym,
                'gross_base' => $vals['gross']->__toString(),
                'deductions_base' => $ded->__toString(),
                'net_base' => $vals['net']->__toString(),
            ];
        }

        return [
            'summary' => [
                'base_currency_code' => $baseCurrency,
                'date_from' => $from,
                'date_to' => $to,
                'total_gross_base' => $totalGross->__toString(),
                'total_deductions_base' => $totalDeductions->__toString(),
                'total_net_base' => $totalNet->__toString(),
                'effective_deduction_rate_percent' => $deductionRatePct,
                'fixed_income_base' => $fixedIncome->__toString(),
                'variable_income_base' => $variableIncome->__toString(),
                'fixed_share_percent' => $fixedSharePct,
                'record_count' => $records->count(),
            ],
            'by_source' => $bySourceList,
            'by_type' => $byTypeList,
            'by_deduction_type' => $byDeductionList,
            'monthly_trend' => $monthlyTrend,
        ];
    }
}
