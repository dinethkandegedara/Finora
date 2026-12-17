<?php

declare(strict_types=1);

namespace App\Domains\Intelligence\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Intelligence\Models\FinancialInsight;
use Brick\Math\BigDecimal;

class FinancialInsightsGeneratorService
{
    public function __construct(
        private readonly FinancialContextSnapshotBuilder $snapshotBuilder,
    ) {}

    public function generateForUser(User $user): int
    {
        $snap = $this->snapshotBuilder->build($user, 'this_month');
        $ym = now()->format('Y-m');
        $created = 0;

        $savingsRate = BigDecimal::of((string) $snap['savings_rate_pct']);
        $currency = (string) $snap['currency_code'];

        // Insight 1: Savings Rate Assessment
        $savingsInsight = FinancialInsight::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'dedup_key' => "savings_rate:{$ym}"],
            [
                'insight_type' => 'savings_rate',
                'severity' => $savingsRate->isGreaterThanOrEqualTo(20) ? 'info' : 'warning',
                'title' => $savingsRate->isGreaterThanOrEqualTo(20)
                    ? "Strong Savings Rate ({$snap['savings_rate_pct']}%)"
                    : "Savings Rate Below 20% Target ({$snap['savings_rate_pct']}%)",
                'summary' => sprintf(
                    'This period you earned %s %s and spent %s %s, leaving a net surplus of %s %s.',
                    $currency,
                    $snap['total_income'],
                    $currency,
                    $snap['total_expenses'],
                    $currency,
                    $snap['net_surplus'],
                ),
                'citations_json' => [
                    ['label' => 'Income Statement', 'route' => '/reports', 'value' => "{$snap['savings_rate_pct']}%"],
                ],
            ],
        );
        if ($savingsInsight->wasRecentlyCreated) {
            $created++;
        }

        // Insight 2: Gold Pawn Exposure
        if ((int) ($snap['gold_pawn_count'] ?? 0) > 0) {
            $pawnInsight = FinancialInsight::query()->withoutTenantScope()->firstOrCreate(
                ['user_id' => $user->id, 'dedup_key' => "gold_pawn_exposure:{$ym}"],
                [
                    'insight_type' => 'debt_strategy',
                    'severity' => 'warning',
                    'title' => "Active Gold Pawn Exposure ({$snap['gold_pawn_count']} ticket)",
                    'summary' => sprintf(
                        'You have %s %s in active gold pawn principal. Prioritizing interest payments before maturity protects your pledged gold.',
                        $currency,
                        $snap['gold_pawn_principal'],
                    ),
                    'citations_json' => [
                        ['label' => 'Liabilities & Gold Pawn Vault', 'route' => '/liabilities', 'value' => "{$currency} {$snap['gold_pawn_principal']}"],
                    ],
                ],
            );
            if ($pawnInsight->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }
}
