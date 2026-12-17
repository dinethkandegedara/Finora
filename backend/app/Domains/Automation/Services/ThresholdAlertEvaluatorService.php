<?php

declare(strict_types=1);

namespace App\Domains\Automation\Services;

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Automation\Enums\AlertSeverity;
use App\Domains\Automation\Models\FinancialAlert;
use App\Domains\Identity\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class ThresholdAlertEvaluatorService
{
    public function evaluateUserAccounts(User $user, string $lowBalanceThreshold = '5000.00'): int
    {
        $created = 0;
        $threshold = BigDecimal::of($lowBalanceThreshold);
        $today = now()->format('Y-m-d');

        $accounts = FinancialAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('is_archived', false)
            ->get();

        foreach ($accounts as $acc) {
            $balance = BigDecimal::of((string) $acc->current_balance);

            if ($acc->account_type !== AccountType::CREDIT_CARD && $balance->isLessThan($threshold)) {
                $alert = FinancialAlert::query()->withoutTenantScope()->firstOrCreate(
                    ['user_id' => $user->id, 'dedup_key' => sprintf('low_balance:%d:%s', $acc->id, $today)],
                    [
                        'alert_type' => 'low_balance',
                        'severity' => AlertSeverity::Warning,
                        'title' => "Low Balance Alert: {$acc->name}",
                        'body' => sprintf('Balance (%s %s) is below your threshold of %s.', $acc->currency_code, $balance->toScale(2, RoundingMode::HalfUp)->__toString(), $threshold->toScale(2, RoundingMode::HalfUp)->__toString()),
                        'entity_type' => 'financial_account',
                        'entity_id' => $acc->id,
                        'action_url' => "/accounts/{$acc->id}",
                    ],
                );
                if ($alert->wasRecentlyCreated) {
                    $created++;
                }
            }

            if ($acc->account_type === AccountType::CREDIT_CARD && $acc->credit_limit !== null) {
                $limit = BigDecimal::of((string) $acc->credit_limit);
                if ($limit->isGreaterThan(0)) {
                    $used = $balance->abs();
                    $utilPct = $used->dividedBy($limit, 4, RoundingMode::HalfUp)->multipliedBy(100);
                    if ($utilPct->isGreaterThanOrEqualTo(80)) {
                        $alert = FinancialAlert::query()->withoutTenantScope()->firstOrCreate(
                            ['user_id' => $user->id, 'dedup_key' => sprintf('cc_util:%d:%s', $acc->id, $today)],
                            [
                                'alert_type' => 'credit_utilization',
                                'severity' => AlertSeverity::Critical,
                                'title' => "High Credit Utilization: {$acc->name}",
                                'body' => sprintf('Utilization is at %s%% of your credit limit.', $utilPct->toScale(1, RoundingMode::HalfUp)->__toString()),
                                'entity_type' => 'financial_account',
                                'entity_id' => $acc->id,
                                'action_url' => "/accounts/{$acc->id}",
                            ],
                        );
                        if ($alert->wasRecentlyCreated) {
                            $created++;
                        }
                    }
                }
            }
        }

        return $created;
    }
}
