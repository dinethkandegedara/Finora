<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Services;

use App\Domains\Calendar\Enums\OccurrenceStatus;
use App\Domains\Calendar\Enums\ScheduleDirection;
use App\Domains\Calendar\Models\ScheduleOccurrence;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\DTOs\CreateTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\TransactionPostingService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class OccurrenceLifecycleService
{
    public function __construct(
        private readonly TransactionPostingService $postingService,
    ) {}

    /**
     * Pay a scheduled occurrence by posting a real Transaction and preserving expected_amount for variance.
     *
     * @param  array{financial_account_id: int, actual_amount?: string|int|float, actual_date?: string, category_id?: int|null, notes?: string|null}  $data
     */
    public function pay(User $user, ScheduleOccurrence $occurrence, array $data): ScheduleOccurrence
    {
        if ($occurrence->status === OccurrenceStatus::Completed) {
            throw new ConflictHttpException('OCCURRENCE_ALREADY_COMPLETED');
        }

        return DB::transaction(function () use ($user, $occurrence, $data): ScheduleOccurrence {
            $schedule = $occurrence->schedule;
            $version = $occurrence->version;

            $actualAmount = BigDecimal::of((string) ($data['actual_amount'] ?? $occurrence->expected_amount))
                ->toScale(4, RoundingMode::HalfUp)
                ->__toString();
            $actualDate = (string) ($data['actual_date'] ?? CarbonImmutable::today()->format('Y-m-d'));
            $direction = $schedule !== null ? $schedule->direction : ScheduleDirection::Outflow;

            $txType = $direction === ScheduleDirection::Inflow
                ? TransactionType::INCOME
                : TransactionType::EXPENSE;

            $transaction = $this->postingService->create($user, new CreateTransactionDto(
                transactionType: $txType,
                financialAccountId: (int) $data['financial_account_id'],
                transactionDate: $actualDate,
                amount: $actualAmount,
                description: $schedule !== null ? $schedule->title : 'Scheduled Payment',
                categoryId: array_key_exists('category_id', $data)
                    ? ($data['category_id'] !== null ? (int) $data['category_id'] : null)
                    : $version?->category_id,
                notes: isset($data['notes']) ? (string) $data['notes'] : null,
            ));

            $occurrence->actual_amount = $actualAmount;
            $occurrence->actual_date = $actualDate;
            $occurrence->linked_transaction_id = $transaction->id;
            $occurrence->status = OccurrenceStatus::Completed;
            if (isset($data['notes'])) {
                $occurrence->notes = (string) $data['notes'];
            }
            $occurrence->save();

            return $occurrence->fresh(['schedule', 'linkedTransaction']) ?? $occurrence;
        });
    }

    /**
     * Match an existing posted transaction without creating a duplicate transaction.
     */
    public function matchExisting(User $user, ScheduleOccurrence $occurrence, int $transactionId): ScheduleOccurrence
    {
        if ($occurrence->status === OccurrenceStatus::Completed) {
            throw new ConflictHttpException('OCCURRENCE_ALREADY_COMPLETED');
        }

        /** @var Transaction $tx */
        $tx = Transaction::query()
            ->where('user_id', $user->id)
            ->findOrFail($transactionId);

        $occurrence->actual_amount = $tx->amount;
        $occurrence->actual_date = $tx->transaction_date->format('Y-m-d');
        $occurrence->linked_transaction_id = $tx->id;
        $occurrence->status = OccurrenceStatus::Completed;
        $occurrence->save();

        return $occurrence->fresh(['schedule', 'linkedTransaction']) ?? $occurrence;
    }

    public function skip(ScheduleOccurrence $occurrence, ?string $reason = null): ScheduleOccurrence
    {
        if ($occurrence->status === OccurrenceStatus::Completed) {
            throw new ConflictHttpException('OCCURRENCE_ALREADY_COMPLETED');
        }

        $occurrence->status = OccurrenceStatus::Skipped;
        if ($reason !== null) {
            $occurrence->notes = $reason;
        }
        $occurrence->save();

        return $occurrence->fresh() ?? $occurrence;
    }

    public function snooze(ScheduleOccurrence $occurrence, string $newDueDate, ?string $notes = null): ScheduleOccurrence
    {
        if ($occurrence->status === OccurrenceStatus::Completed) {
            throw new ConflictHttpException('OCCURRENCE_ALREADY_COMPLETED');
        }

        $today = CarbonImmutable::today()->format('Y-m-d');
        $occurrence->due_date = $newDueDate;
        $occurrence->is_manual_override = true;
        $occurrence->status = $newDueDate < $today
            ? OccurrenceStatus::Overdue
            : ($newDueDate === $today ? OccurrenceStatus::Due : OccurrenceStatus::Upcoming);
        if ($notes !== null) {
            $occurrence->notes = $notes;
        }
        $occurrence->save();

        return $occurrence->fresh() ?? $occurrence;
    }

    /**
     * Transition upcoming/due occurrences with due_date < today to overdue, and due_date === today to due.
     *
     * @return array{marked_overdue: int, marked_due: int}
     */
    public function transitionOverdueAndDue(?string $asOfDate = null): array
    {
        $today = $asOfDate ?? CarbonImmutable::today()->format('Y-m-d');

        $markedOverdue = ScheduleOccurrence::query()
            ->withoutTenantScope()
            ->whereIn('status', [OccurrenceStatus::Upcoming->value, OccurrenceStatus::Due->value])
            ->where('due_date', '<', $today)
            ->update(['status' => OccurrenceStatus::Overdue->value]);

        $markedDue = ScheduleOccurrence::query()
            ->withoutTenantScope()
            ->where('status', OccurrenceStatus::Upcoming->value)
            ->where('due_date', '=', $today)
            ->update(['status' => OccurrenceStatus::Due->value]);

        return [
            'marked_overdue' => $markedOverdue,
            'marked_due' => $markedDue,
        ];
    }
}
