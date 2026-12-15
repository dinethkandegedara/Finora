<?php

declare(strict_types=1);

namespace App\Domains\Planning\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Planning\Models\FinancialScenario;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

final class ScenarioComparisonService
{
    public function __construct(
        private readonly CashFlowProjectionService $cashFlowService,
    ) {}

    /**
     * Compare Baseline cash flow against up to 3 saved scenarios side-by-side.
     *
     * @param  list<int>  $scenarioIds
     * @return array<string, mixed>
     */
    public function compare(User $user, array $scenarioIds, int $horizonDays = 90): array
    {
        $days = max(7, min(365, $horizonDays));
        $baseline = $this->cashFlowService->project($user, 'monthly', $days);
        $baseEnding = BigDecimal::of((string) $baseline['ending_projected_balance_base']);
        $baseLowest = BigDecimal::of((string) $baseline['lowest_projected_balance_base']);

        $today = CarbonImmutable::today();
        $windowEnd = $today->addDays($days - 1);

        $scenarios = FinancialScenario::query()
            ->where('user_id', $user->id)
            ->whereIn('id', $scenarioIds)
            ->with('adjustments')
            ->get();

        $results = [];
        foreach ($scenarios as $scenario) {
            /** @var list<array{date: string, direction: string, amount: string}> $expanded */
            $expanded = [];
            foreach ($scenario->adjustments as $adj) {
                $dt = CarbonImmutable::createFromFormat('!Y-m-d', substr($adj->effective_date, 0, 10), 'UTC');
                if ($dt === null) {
                    continue;
                }
                if ($adj->frequency === 'monthly') {
                    $cursor = $dt;
                    while ($cursor->lte($windowEnd)) {
                        $expanded[] = [
                            'date' => $cursor->format('Y-m-d'),
                            'direction' => $adj->direction,
                            'amount' => $adj->amount,
                        ];
                        $cursor = $cursor->addMonthNoOverflow();
                    }
                } else {
                    $expanded[] = [
                        'date' => $dt->format('Y-m-d'),
                        'direction' => $adj->direction,
                        'amount' => $adj->amount,
                    ];
                }
            }

            $proj = $this->cashFlowService->project($user, 'monthly', $days, $expanded);
            $scenEnding = BigDecimal::of((string) $proj['ending_projected_balance_base']);
            $scenLowest = BigDecimal::of((string) $proj['lowest_projected_balance_base']);

            $results[] = [
                'scenario_id' => $scenario->id,
                'name' => $scenario->name,
                'ending_projected_balance_base' => $proj['ending_projected_balance_base'],
                'lowest_projected_balance_base' => $proj['lowest_projected_balance_base'],
                'first_negative_date' => $proj['first_negative_date'],
                'ending_delta_vs_baseline_base' => $scenEnding->minus($baseEnding)->toScale(4, RoundingMode::HalfUp)->__toString(),
                'lowest_delta_vs_baseline_base' => $scenLowest->minus($baseLowest)->toScale(4, RoundingMode::HalfUp)->__toString(),
            ];
        }

        return [
            'horizon_days' => $days,
            'base_currency_code' => $baseline['base_currency_code'],
            'baseline' => [
                'name' => 'Baseline (Current Plan)',
                'ending_projected_balance_base' => $baseline['ending_projected_balance_base'],
                'lowest_projected_balance_base' => $baseline['lowest_projected_balance_base'],
                'first_negative_date' => $baseline['first_negative_date'],
            ],
            'scenarios' => $results,
        ];
    }
}
