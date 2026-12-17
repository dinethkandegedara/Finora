<?php

declare(strict_types=1);

namespace App\Domains\Automation\Services;

use App\Domains\Automation\Enums\AlertSeverity;
use App\Domains\Automation\Models\FinancialAlert;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class UnusualTransactionOutlierService
{
    /**
     * Deterministic IQR/mean-multiple outlier detector (zero AI hallucination).
     * Flags expenses >= 2.5x the user's historical category average (minimum 3 samples).
     *
     * @return list<int> Flagged transaction IDs
     */
    public function scanUser(User $user): array
    {
        $expenses = Transaction::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('status', TransactionStatus::POSTED->value)
            ->where('transaction_type', TransactionType::EXPENSE->value)
            ->orderByDesc('transaction_date')
            ->limit(200)
            ->get();

        /** @var array<int, list<Transaction>> $byCat */
        $byCat = [];
        foreach ($expenses as $tx) {
            if ($tx->category_id === null) {
                continue;
            }
            $byCat[$tx->category_id][] = $tx;
        }

        $flagged = [];
        foreach ($byCat as $catTxns) {
            if (count($catTxns) < 3) {
                continue;
            }

            $sum = BigDecimal::zero();
            foreach ($catTxns as $tx) {
                $sum = $sum->plus(BigDecimal::of((string) $tx->amount));
            }
            $avg = $sum->dividedBy(count($catTxns), 4, RoundingMode::HalfUp);
            $threshold = $avg->multipliedBy('2.5');

            foreach ($catTxns as $tx) {
                $amt = BigDecimal::of((string) $tx->amount);
                if ($amt->isGreaterThanOrEqualTo($threshold)) {
                    $flagged[] = $tx->id;
                    FinancialAlert::query()->withoutTenantScope()->firstOrCreate(
                        ['user_id' => $user->id, 'dedup_key' => sprintf('outlier_tx:%d', $tx->id)],
                        [
                            'alert_type' => 'unusual_transaction',
                            'severity' => AlertSeverity::Warning,
                            'title' => "Unusual Expense Detected: {$tx->description}",
                            'body' => sprintf('Amount %s is >= 2.5x your category average (%s).', $amt->toScale(2, RoundingMode::HalfUp)->__toString(), $avg->toScale(2, RoundingMode::HalfUp)->__toString()),
                            'entity_type' => 'transaction',
                            'entity_id' => $tx->id,
                            'action_url' => '/transactions',
                        ],
                    );
                }
            }
        }

        return $flagged;
    }
}
