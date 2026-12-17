<?php

declare(strict_types=1);

namespace App\Domains\Intelligence\Services;

use App\Domains\Intelligence\Contracts\AiGatewayContract;

class DeterministicFallbackAiGateway implements AiGatewayContract
{
    /**
     * @param  array<string, mixed>  $authoritativeSnapshot
     * @return array{content: string, provider: string, tokens_used: int}
     */
    public function explain(string $sanitizedPrompt, array $authoritativeSnapshot): array
    {
        $currency = (string) ($authoritativeSnapshot['currency_code'] ?? 'USD');
        $income = (string) ($authoritativeSnapshot['total_income'] ?? '0.00');
        $expenses = (string) ($authoritativeSnapshot['total_expenses'] ?? '0.00');
        $surplus = (string) ($authoritativeSnapshot['net_surplus'] ?? '0.00');
        $savingsRate = (string) ($authoritativeSnapshot['savings_rate_pct'] ?? '0.00');
        $netWorth = (string) ($authoritativeSnapshot['net_worth'] ?? '0.00');
        $healthScore = (string) ($authoritativeSnapshot['health_score'] ?? '0');

        $content = sprintf(
            "Based on your authoritative Finora ledger snapshot (%s):\n"
            ."- Period Income: %s %s | Expenses: %s %s | Net Surplus: %s %s (%s%% savings rate)\n"
            ."- Current Net Worth: %s %s | Financial Health Score: %s/100\n"
            .'Note: All figures above are computed deterministically by Finora\'s BigDecimal ledger engine (read-only mode).',
            $currency,
            $currency,
            $income,
            $currency,
            $expenses,
            $currency,
            $surplus,
            $savingsRate,
            $currency,
            $netWorth,
            $healthScore,
        );

        return [
            'content' => $content,
            'provider' => 'deterministic_fallback',
            'tokens_used' => 0,
        ];
    }
}
