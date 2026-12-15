<?php

declare(strict_types=1);

namespace App\Domains\Activities\Services;

use App\Domains\Activities\Models\ActivitySummary;
use App\Domains\Activities\Models\IncomeActivity;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\DTOs\CreateTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\TransactionPostingService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

final class ActivitySummaryService
{
    public function __construct(
        private readonly TransactionPostingService $postingService,
    ) {}

    /**
     * Log a summary-based shift/week/month entry without forcing per-ride logging.
     * Optionally posts net/gross income to a real FinancialAccount atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function logSummary(User $user, IncomeActivity $activity, array $data): ActivitySummary
    {
        return DB::transaction(function () use ($user, $activity, $data): ActivitySummary {
            $gross = BigDecimal::of((string) ($data['gross_revenue'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
            $costs = BigDecimal::of((string) ($data['operating_costs'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
            $endDate = (string) $data['period_end_date'];

            $linkedTxId = null;
            if (isset($data['post_income_to_account_id']) && $gross->isPositive()) {
                $tx = $this->postingService->create($user, new CreateTransactionDto(
                    transactionType: TransactionType::INCOME,
                    financialAccountId: (int) $data['post_income_to_account_id'],
                    transactionDate: $endDate,
                    amount: $gross->__toString(),
                    description: 'Activity Earnings: '.$activity->name,
                    categoryId: isset($data['income_category_id']) ? (int) $data['income_category_id'] : null,
                    notes: isset($data['notes']) ? (string) $data['notes'] : null,
                ));
                $linkedTxId = $tx->id;
            }

            return ActivitySummary::query()->create([
                'user_id' => $user->id,
                'income_activity_id' => $activity->id,
                'period_start_date' => (string) $data['period_start_date'],
                'period_end_date' => $endDate,
                'gross_revenue' => $gross->__toString(),
                'operating_costs' => $costs->__toString(),
                'distance_km' => isset($data['distance_km'])
                    ? BigDecimal::of((string) $data['distance_km'])->toScale(2, RoundingMode::HalfUp)->__toString()
                    : null,
                'working_hours' => isset($data['working_hours'])
                    ? BigDecimal::of((string) $data['working_hours'])->toScale(2, RoundingMode::HalfUp)->__toString()
                    : null,
                'trip_or_job_count' => isset($data['trip_or_job_count']) ? (int) $data['trip_or_job_count'] : null,
                'linked_transaction_id' => $linkedTxId,
                'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
            ]);
        });
    }
}
