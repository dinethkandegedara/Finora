<?php

declare(strict_types=1);

namespace App\Domains\Planning\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Planning\Models\FinancialSafetyRule;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class SafetyMarginService
{
    public function __construct(
        private readonly CashFlowProjectionService $cashFlowService,
    ) {}

    public function getOrCreateRule(User $user): FinancialSafetyRule
    {
        return FinancialSafetyRule::query()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'min_liquid_balance_base' => '0.0000',
                'warning_buffer_days' => 14,
                'max_debt_to_income_percent' => '40.00',
                'min_emergency_months' => 3,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRule(User $user, array $data): FinancialSafetyRule
    {
        $rule = $this->getOrCreateRule($user);

        if (isset($data['min_liquid_balance_base'])) {
            $rule->min_liquid_balance_base = BigDecimal::of((string) $data['min_liquid_balance_base'])
                ->toScale(4, RoundingMode::HalfUp)
                ->__toString();
        }
        if (isset($data['warning_buffer_days'])) {
            $rule->warning_buffer_days = (int) $data['warning_buffer_days'];
        }
        if (isset($data['max_debt_to_income_percent'])) {
            $rule->max_debt_to_income_percent = BigDecimal::of((string) $data['max_debt_to_income_percent'])
                ->toScale(2, RoundingMode::HalfUp)
                ->__toString();
        }
        if (isset($data['min_emergency_months'])) {
            $rule->min_emergency_months = (int) $data['min_emergency_months'];
        }
        $rule->save();

        return $rule->fresh() ?? $rule;
    }

    /**
     * @return array<string, mixed>
     */
    public function evaluateMargin(User $user, int $horizonDays = 90): array
    {
        $rule = $this->getOrCreateRule($user);
        $projection = $this->cashFlowService->project($user, 'daily', $horizonDays);

        $minFloor = BigDecimal::of($rule->min_liquid_balance_base)->toScale(4, RoundingMode::HalfUp);
        $lowest = BigDecimal::of((string) $projection['lowest_projected_balance_base'])->toScale(4, RoundingMode::HalfUp);

        $firstBreachDate = null;
        /** @var list<array<string, mixed>> $periods */
        $periods = is_array($projection['periods']) ? $projection['periods'] : [];
        foreach ($periods as $day) {
            $closing = BigDecimal::of((string) $day['closing_base']);
            if ($closing->isLessThan($minFloor)) {
                $firstBreachDate = (string) $day['date_from'];
                break;
            }
        }

        $isBreached = $lowest->isLessThan($minFloor);
        $breachAmount = $isBreached
            ? $minFloor->minus($lowest)->toScale(4, RoundingMode::HalfUp)->__toString()
            : '0.0000';

        $safetyStatus = $isBreached
            ? 'breached'
            : ($lowest->isLessThan($minFloor->multipliedBy('1.20')) ? 'warning' : 'safe');

        return [
            'rule' => $rule,
            'base_currency_code' => $projection['base_currency_code'],
            'lowest_projected_balance_base' => $lowest->__toString(),
            'lowest_balance_date' => $projection['lowest_balance_date'],
            'min_liquid_balance_base' => $minFloor->__toString(),
            'is_breached' => $isBreached,
            'breach_amount_base' => $breachAmount,
            'first_breach_date' => $firstBreachDate,
            'safety_status' => $safetyStatus,
        ];
    }
}
