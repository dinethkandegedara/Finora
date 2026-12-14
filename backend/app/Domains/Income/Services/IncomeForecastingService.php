<?php

declare(strict_types=1);

namespace App\Domains\Income\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Income\Enums\ExpectedIncomeStatus;
use App\Domains\Income\Enums\IncomeStabilityType;
use App\Domains\Income\Enums\PayCadence;
use App\Domains\Income\Models\ExpectedIncome;
use App\Domains\Income\Models\IncomeRecord;
use App\Domains\Income\Models\IncomeSource;
use App\Domains\Transactions\Enums\TransactionStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

class IncomeForecastingService
{
    /**
     * @return array<string, mixed>
     */
    public function forecast(User $user, int $monthsAhead = 6): array
    {
        $monthsAhead = in_array($monthsAhead, [3, 6, 12], true) ? $monthsAhead : 6;
        $profile = $user->financialProfile;
        $baseCurrency = strtoupper($profile !== null ? $profile->base_currency_code : 'USD');

        $sources = IncomeSource::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->get();

        $historyStart = Carbon::today()->subMonths(12)->startOfMonth();
        $records = IncomeRecord::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->whereDate('received_date', '>=', $historyStart->toDateString())
            ->whereHas('transaction', static function ($q): void {
                $q->where('status', TransactionStatus::POSTED->value);
            })
            ->get();

        // Group historical monthly base_net totals per source & overall
        /** @var array<int, array<string, BigDecimal>> $sourceMonthly */
        $sourceMonthly = [];
        /** @var array<string, BigDecimal> $overallMonthly */
        $overallMonthly = [];

        foreach ($records as $rec) {
            $ym = $rec->received_date->format('Y-m');
            $val = BigDecimal::of($rec->base_net_amount);

            $sourceMonthly[$rec->income_source_id][$ym] = ($sourceMonthly[$rec->income_source_id][$ym] ?? BigDecimal::zero())
                ->plus($val)
                ->toScale(4, RoundingMode::HalfEven);

            $overallMonthly[$ym] = ($overallMonthly[$ym] ?? BigDecimal::zero())
                ->plus($val)
                ->toScale(4, RoundingMode::HalfEven);
        }

        $distinctHistoryMonths = count($overallMonthly);
        $lowHistory = $distinctHistoryMonths < 2;

        // Compute per-source monthly bands (conservative, baseline, optimistic)
        /** @var array<int, array{conservative: BigDecimal, baseline: BigDecimal, optimistic: BigDecimal, is_fixed: bool}> $sourceBands */
        $sourceBands = [];
        foreach ($sources as $src) {
            $isFixed = $src->stability_type === IncomeStabilityType::FIXED;
            if ($isFixed) {
                $monthly = $this->projectFixedSourceMonthly($src);
                $sourceBands[$src->id] = [
                    'conservative' => $monthly,
                    'baseline' => $monthly,
                    'optimistic' => $monthly,
                    'is_fixed' => true,
                ];
            } else {
                $histValues = array_values($sourceMonthly[$src->id] ?? []);
                if (count($histValues) >= 2) {
                    $stats = $this->computePercentileBands($histValues);
                    $sourceBands[$src->id] = [
                        'conservative' => $stats['p25'],
                        'baseline' => $stats['p50'],
                        'optimistic' => $stats['p75'],
                        'is_fixed' => false,
                    ];
                } else {
                    $fallback = $this->projectFixedSourceMonthly($src);
                    $sourceBands[$src->id] = [
                        'conservative' => $fallback->multipliedBy('0.80')->toScale(4, RoundingMode::HalfEven),
                        'baseline' => $fallback,
                        'optimistic' => $fallback->multipliedBy('1.20')->toScale(4, RoundingMode::HalfEven),
                        'is_fixed' => false,
                    ];
                }
            }
        }

        // Load upcoming expected incomes across forecast window
        $windowStart = Carbon::today()->startOfMonth();
        $windowEnd = Carbon::today()->addMonths($monthsAhead)->endOfMonth();

        $expectedIncomes = ExpectedIncome::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->whereIn('status', [
                ExpectedIncomeStatus::EXPECTED->value,
                ExpectedIncomeStatus::PARTIALLY_RECEIVED->value,
            ])
            ->whereDate('expected_date', '>=', $windowStart->toDateString())
            ->whereDate('expected_date', '<=', $windowEnd->toDateString())
            ->get();

        /** @var array<string, array<int, BigDecimal>> $expectedByMonthSource */
        $expectedByMonthSource = [];
        foreach ($expectedIncomes as $exp) {
            $ym = $exp->expected_date->format('Y-m');
            $remaining = BigDecimal::of($exp->expected_net_amount)
                ->minus(BigDecimal::of($exp->received_net_amount));
            if (! $remaining->isPositive()) {
                continue;
            }
            $weighted = $remaining
                ->multipliedBy((string) $exp->probability_percent)
                ->dividedBy('100', 4, RoundingMode::HalfEven);

            $expectedByMonthSource[$ym][$exp->income_source_id] = ($expectedByMonthSource[$ym][$exp->income_source_id] ?? BigDecimal::zero())
                ->plus($weighted)
                ->toScale(4, RoundingMode::HalfEven);
        }

        $monthlyForecast = [];
        $totalFixedBase = BigDecimal::zero();
        $totalVariableBase = BigDecimal::zero();

        for ($i = 1; $i <= $monthsAhead; $i++) {
            $ym = Carbon::today()->startOfMonth()->addMonths($i)->format('Y-m');
            $cons = BigDecimal::zero();
            $base = BigDecimal::zero();
            $opt = BigDecimal::zero();
            $fixedShare = BigDecimal::zero();
            $varShare = BigDecimal::zero();

            $handledSources = [];
            foreach ($sourceBands as $srcId => $bands) {
                if (isset($expectedByMonthSource[$ym][$srcId])) {
                    // Use confirmed probability-weighted expected income instead of generic baseline (zero double-counting!)
                    $expAmt = $expectedByMonthSource[$ym][$srcId];
                    $cons = $cons->plus($expAmt);
                    $base = $base->plus($expAmt);
                    $opt = $opt->plus($expAmt);
                    if ($bands['is_fixed']) {
                        $fixedShare = $fixedShare->plus($expAmt);
                    } else {
                        $varShare = $varShare->plus($expAmt);
                    }
                    $handledSources[$srcId] = true;
                } else {
                    $cons = $cons->plus($bands['conservative']);
                    $base = $base->plus($bands['baseline']);
                    $opt = $opt->plus($bands['optimistic']);
                    if ($bands['is_fixed']) {
                        $fixedShare = $fixedShare->plus($bands['baseline']);
                    } else {
                        $varShare = $varShare->plus($bands['baseline']);
                    }
                }
            }

            // Include any expected incomes whose source was inactive
            foreach ($expectedByMonthSource[$ym] ?? [] as $srcId => $expAmt) {
                if (! isset($handledSources[$srcId])) {
                    $cons = $cons->plus($expAmt);
                    $base = $base->plus($expAmt);
                    $opt = $opt->plus($expAmt);
                    $varShare = $varShare->plus($expAmt);
                }
            }

            $totalFixedBase = $totalFixedBase->plus($fixedShare);
            $totalVariableBase = $totalVariableBase->plus($varShare);

            $monthlyForecast[] = [
                'month' => $ym,
                'conservative_base' => $cons->toScale(4, RoundingMode::HalfEven)->__toString(),
                'baseline_base' => $base->toScale(4, RoundingMode::HalfEven)->__toString(),
                'optimistic_base' => $opt->toScale(4, RoundingMode::HalfEven)->__toString(),
                'fixed_share_base' => $fixedShare->toScale(4, RoundingMode::HalfEven)->__toString(),
                'variable_share_base' => $varShare->toScale(4, RoundingMode::HalfEven)->__toString(),
            ];
        }

        $totalProjected = $totalFixedBase->plus($totalVariableBase);
        $fixedRatioPct = $totalProjected->isPositive()
            ? $totalFixedBase->dividedBy($totalProjected, 6, RoundingMode::HalfEven)->multipliedBy('100')->toScale(2, RoundingMode::HalfEven)->__toString()
            : '0.00';
        $variableRatioPct = $totalProjected->isPositive()
            ? BigDecimal::of('100.00')->minus(BigDecimal::of($fixedRatioPct))->toScale(2, RoundingMode::HalfEven)->__toString()
            : '0.00';

        $cov = $this->computeCoefficientOfVariation(array_values($overallMonthly));
        $stabilityScore = $this->determineStabilityScore($cov, (float) $fixedRatioPct, $lowHistory);

        return [
            'base_currency_code' => $baseCurrency,
            'months_ahead' => $monthsAhead,
            'confidence' => $lowHistory ? 'low_history' : ($distinctHistoryMonths >= 6 ? 'high' : 'moderate'),
            'history_months_analyzed' => $distinctHistoryMonths,
            'coefficient_of_variation' => $cov,
            'stability_score' => $stabilityScore,
            'fixed_vs_variable_ratio' => [
                'fixed_percent' => $fixedRatioPct,
                'variable_percent' => $variableRatioPct,
            ],
            'monthly_forecast' => $monthlyForecast,
        ];
    }

    private function projectFixedSourceMonthly(IncomeSource $src): BigDecimal
    {
        $raw = $src->expected_net_amount ?? $src->expected_gross_amount;
        if ($raw === null) {
            return BigDecimal::zero()->toScale(4, RoundingMode::HalfEven);
        }

        $amount = BigDecimal::of($raw);
        $factor = match ($src->pay_cadence) {
            PayCadence::WEEKLY => '4.3333',
            PayCadence::BIWEEKLY => '2.1667',
            PayCadence::SEMI_MONTHLY => '2.0000',
            PayCadence::MONTHLY => '1.0000',
            PayCadence::QUARTERLY => '0.3333',
            PayCadence::ANNUAL => '0.0833',
            PayCadence::IRREGULAR => '0.0000',
        };

        return $amount->multipliedBy($factor)->toScale(4, RoundingMode::HalfEven);
    }

    /**
     * @param  list<BigDecimal>  $values
     * @return array{p25: BigDecimal, p50: BigDecimal, p75: BigDecimal}
     */
    private function computePercentileBands(array $values): array
    {
        usort($values, static fn (BigDecimal $a, BigDecimal $b): int => $a->compareTo($b));

        return [
            'p25' => $this->percentile($values, 0.25),
            'p50' => $this->percentile($values, 0.50),
            'p75' => $this->percentile($values, 0.75),
        ];
    }

    /**
     * @param  list<BigDecimal>  $sorted
     */
    private function percentile(array $sorted, float $p): BigDecimal
    {
        $n = count($sorted);
        if ($n === 0) {
            return BigDecimal::zero()->toScale(4, RoundingMode::HalfEven);
        }
        if ($n === 1) {
            return $sorted[0]->toScale(4, RoundingMode::HalfEven);
        }

        $pos = $p * ($n - 1);
        $lower = (int) floor($pos);
        $upper = (int) ceil($pos);
        if ($lower === $upper) {
            return $sorted[$lower]->toScale(4, RoundingMode::HalfEven);
        }

        $weight = BigDecimal::of(number_format($pos - $lower, 6, '.', ''));
        $diff = $sorted[$upper]->minus($sorted[$lower]);

        return $sorted[$lower]->plus($diff->multipliedBy($weight))->toScale(4, RoundingMode::HalfEven);
    }

    /**
     * @param  list<BigDecimal>  $values
     */
    private function computeCoefficientOfVariation(array $values): string
    {
        $n = count($values);
        if ($n < 2) {
            return '0.0000';
        }

        $sum = BigDecimal::zero();
        foreach ($values as $v) {
            $sum = $sum->plus($v);
        }
        $mean = $sum->dividedBy((string) $n, 6, RoundingMode::HalfEven);
        if (! $mean->isPositive()) {
            return '0.0000';
        }

        $sqDiffSum = 0.0;
        $meanFloat = (float) $mean->__toString();
        foreach ($values as $v) {
            $diff = (float) $v->__toString() - $meanFloat;
            $sqDiffSum += $diff * $diff;
        }

        $stdDev = sqrt($sqDiffSum / $n);
        $cov = $stdDev / $meanFloat;

        return BigDecimal::of(number_format($cov, 6, '.', ''))->toScale(4, RoundingMode::HalfEven)->__toString();
    }

    private function determineStabilityScore(string $covStr, float $fixedPercent, bool $lowHistory): string
    {
        if ($lowHistory) {
            return $fixedPercent >= 70.0 ? 'high' : ($fixedPercent >= 35.0 ? 'moderate' : 'volatile');
        }

        $cov = (float) $covStr;
        if ($cov <= 0.15 || $fixedPercent >= 75.0) {
            return 'high';
        }
        if ($cov <= 0.35 || $fixedPercent >= 40.0) {
            return 'moderate';
        }

        return 'volatile';
    }
}
