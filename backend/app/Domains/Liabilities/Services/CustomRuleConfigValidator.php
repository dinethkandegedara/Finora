<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Services;

use Brick\Math\BigDecimal;
use InvalidArgumentException;

class CustomRuleConfigValidator
{
    private const MAX_TIERS = 10;

    /**
     * Validates structured custom_rule_config JSON (max 10 tiers, non-overlapping day ranges, non-negative rates/fees).
     *
     * @param  array<string, mixed>|null  $config
     * @return array<string, mixed>
     */
    public function validate(?array $config): array
    {
        if ($config === null) {
            return [];
        }

        if (isset($config['minimum_interest_days'])) {
            $minDays = (int) $config['minimum_interest_days'];
            if ($minDays < 0 || $minDays > 3650) {
                throw new InvalidArgumentException('minimum_interest_days must be between 0 and 3650.');
            }
        }

        foreach (['ticket_fee', 'renewal_fee', 'post_maturity_annual_rate', 'fixed_fee_total'] as $numField) {
            if (isset($config[$numField])) {
                $val = BigDecimal::of((string) $config[$numField]);
                if ($val->isNegative()) {
                    throw new InvalidArgumentException("{$numField} must be non-negative.");
                }
            }
        }

        if (isset($config['tiers'])) {
            if (! is_array($config['tiers'])) {
                throw new InvalidArgumentException('tiers must be a list of tier objects.');
            }
            if (count($config['tiers']) > self::MAX_TIERS) {
                throw new InvalidArgumentException('tiers may contain at most '.self::MAX_TIERS.' entries.');
            }

            $normalized = [];
            foreach ($config['tiers'] as $idx => $tier) {
                if (! is_array($tier) || ! isset($tier['from_day'], $tier['annual_rate'])) {
                    throw new InvalidArgumentException("Tier #{$idx} must include from_day and annual_rate.");
                }
                $fromDay = (int) $tier['from_day'];
                $toDay = array_key_exists('to_day', $tier) && $tier['to_day'] !== null ? (int) $tier['to_day'] : null;
                $rate = BigDecimal::of((string) $tier['annual_rate']);

                if ($fromDay < 1) {
                    throw new InvalidArgumentException("Tier #{$idx} from_day must be >= 1.");
                }
                if ($toDay !== null && $toDay < $fromDay) {
                    throw new InvalidArgumentException("Tier #{$idx} to_day must be >= from_day.");
                }
                if ($rate->isNegative()) {
                    throw new InvalidArgumentException("Tier #{$idx} annual_rate must be non-negative.");
                }

                $normalized[] = [
                    'from_day' => $fromDay,
                    'to_day' => $toDay,
                    'annual_rate' => $rate->__toString(),
                ];
            }

            usort($normalized, static fn (array $a, array $b): int => $a['from_day'] <=> $b['from_day']);

            for ($i = 1, $count = count($normalized); $i < $count; $i++) {
                $prev = $normalized[$i - 1];
                $curr = $normalized[$i];
                if ($prev['to_day'] === null || $curr['from_day'] <= $prev['to_day']) {
                    throw new InvalidArgumentException('Custom rule tiers must not have overlapping day ranges.');
                }
            }

            $config['tiers'] = $normalized;
        }

        return $config;
    }
}
