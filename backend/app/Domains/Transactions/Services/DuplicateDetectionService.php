<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Models\Transaction;
use App\Shared\Money\MoneyMathService;
use Illuminate\Support\Carbon;

class DuplicateDetectionService
{
    /**
     * @return array{
     *     has_exact_match: bool,
     *     has_probable_match: bool,
     *     matches: list<array<string, mixed>>
     * }
     */
    public function check(
        User $user,
        int $financialAccountId,
        string $transactionDate,
        string $amount,
        string $transactionType,
        string $text = '',
    ): array {
        $normalizedAmount = MoneyMathService::normalizeDecimal($amount, 4);
        $fingerprint = TransactionPostingService::computeFingerprint(
            $user->id,
            $financialAccountId,
            $transactionDate,
            $normalizedAmount,
            $transactionType,
            $text,
        );

        $date = Carbon::parse($transactionDate)->startOfDay();
        $fromDate = $date->copy()->subDays(2)->toDateString();
        $toDate = $date->copy()->addDays(2)->toDateString();

        $candidates = Transaction::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('status', TransactionStatus::POSTED->value)
            ->where('financial_account_id', $financialAccountId)
            ->where('transaction_type', $transactionType)
            ->where('amount', $normalizedAmount)
            ->whereDate('transaction_date', '>=', $fromDate)
            ->whereDate('transaction_date', '<=', $toDate)
            ->orderByDesc('transaction_date')
            ->limit(10)
            ->get();

        $matches = [];
        $hasExact = false;
        foreach ($candidates as $cand) {
            $isExact = $cand->duplicate_fingerprint === $fingerprint;
            if ($isExact) {
                $hasExact = true;
            }
            $matches[] = [
                'id' => $cand->id,
                'match_type' => $isExact ? 'exact' : 'probable',
                'transaction_date' => $cand->transaction_date->toDateString(),
                'amount' => $cand->amount,
                'currency_code' => $cand->currency_code,
                'description' => $cand->description,
                'payee' => $cand->payee,
            ];
        }

        return [
            'has_exact_match' => $hasExact,
            'has_probable_match' => $matches !== [],
            'matches' => $matches,
        ];
    }
}
