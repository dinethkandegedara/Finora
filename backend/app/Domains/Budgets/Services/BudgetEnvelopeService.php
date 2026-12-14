<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Services;

use App\Domains\Budgets\Enums\EnvelopeMovementType;
use App\Domains\Budgets\Models\BudgetEnvelope;
use App\Domains\Budgets\Models\EnvelopeMovement;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BudgetEnvelopeService
{
    public function fund(
        User $user,
        BudgetEnvelope $envelope,
        string $amount,
        ?string $memo = null,
        ?int $budgetPeriodId = null,
    ): BudgetEnvelope {
        $amtDec = BigDecimal::of($amount)->toScale(4, RoundingMode::HalfUp);
        if (! $amtDec->isPositive()) {
            throw new FinoraDomainException(ErrorCode::INVALID_MONETARY_AMOUNT, 'Funding amount must be greater than zero.', 422);
        }

        return DB::transaction(function () use ($user, $envelope, $amtDec, $memo, $budgetPeriodId): BudgetEnvelope {
            /** @var BudgetEnvelope $locked */
            $locked = BudgetEnvelope::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($envelope->id);

            $nextBal = BigDecimal::of($locked->current_balance)->plus($amtDec)->toScale(4, RoundingMode::HalfUp);
            $locked->update(['current_balance' => $nextBal->__toString()]);

            EnvelopeMovement::query()->create([
                'user_id' => $user->id,
                'budget_envelope_id' => $locked->id,
                'budget_period_id' => $budgetPeriodId,
                'movement_type' => EnvelopeMovementType::FUND,
                'amount' => $amtDec->__toString(),
                'movement_date' => Carbon::today()->toDateString(),
                'memo' => $memo ?? 'Funded from Unallocated Pool',
            ]);

            return $locked->refresh()->load('category');
        });
    }

    /**
     * @return array{from_envelope: BudgetEnvelope, to_envelope: BudgetEnvelope}
     */
    public function reallocate(
        User $user,
        BudgetEnvelope $from,
        BudgetEnvelope $to,
        string $amount,
        ?string $memo = null,
    ): array {
        if ($from->id === $to->id) {
            throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Cannot reallocate an envelope to itself.', 422);
        }
        if ($from->budget_id !== $to->budget_id) {
            throw new FinoraDomainException(ErrorCode::CURRENCY_MISMATCH, 'Both envelopes must belong to the same budget.', 422);
        }

        $amtDec = BigDecimal::of($amount)->toScale(4, RoundingMode::HalfUp);
        if (! $amtDec->isPositive()) {
            throw new FinoraDomainException(ErrorCode::INVALID_MONETARY_AMOUNT, 'Reallocation amount must be greater than zero.', 422);
        }

        /** @var array{from_envelope: BudgetEnvelope, to_envelope: BudgetEnvelope} $result */
        $result = DB::transaction(function () use ($user, $from, $to, $amtDec, $memo): array {
            // Lock in deterministic ascending ID order to prevent deadlocks
            $ids = [$from->id, $to->id];
            sort($ids);
            $lockedMap = BudgetEnvelope::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var BudgetEnvelope $lockedFrom */
            $lockedFrom = $lockedMap->get($from->id);
            /** @var BudgetEnvelope $lockedTo */
            $lockedTo = $lockedMap->get($to->id);

            $fromBal = BigDecimal::of($lockedFrom->current_balance)->toScale(4, RoundingMode::HalfUp);
            if ($amtDec->isGreaterThan($fromBal)) {
                throw new FinoraDomainException(
                    ErrorCode::VALIDATION_FAILED,
                    "INSUFFICIENT_ENVELOPE_BALANCE: Cannot reallocate {$amtDec} from '{$lockedFrom->name}' (balance {$fromBal}).",
                    422,
                    ['amount' => ['Insufficient envelope balance.']],
                );
            }

            $lockedFrom->update(['current_balance' => $fromBal->minus($amtDec)->toScale(4, RoundingMode::HalfUp)->__toString()]);
            $toBal = BigDecimal::of($lockedTo->current_balance)->plus($amtDec)->toScale(4, RoundingMode::HalfUp);
            $lockedTo->update(['current_balance' => $toBal->__toString()]);

            $today = Carbon::today()->toDateString();
            EnvelopeMovement::query()->create([
                'user_id' => $user->id,
                'budget_envelope_id' => $lockedFrom->id,
                'counter_envelope_id' => $lockedTo->id,
                'movement_type' => EnvelopeMovementType::REALLOCATE_OUT,
                'amount' => $amtDec->__toString(),
                'movement_date' => $today,
                'memo' => $memo ?? "Reallocated to {$lockedTo->name}",
            ]);
            EnvelopeMovement::query()->create([
                'user_id' => $user->id,
                'budget_envelope_id' => $lockedTo->id,
                'counter_envelope_id' => $lockedFrom->id,
                'movement_type' => EnvelopeMovementType::REALLOCATE_IN,
                'amount' => $amtDec->__toString(),
                'movement_date' => $today,
                'memo' => $memo ?? "Reallocated from {$lockedFrom->name}",
            ]);

            return [
                'from_envelope' => $lockedFrom->refresh()->load('category'),
                'to_envelope' => $lockedTo->refresh()->load('category'),
            ];
        });

        return $result;
    }

    public function release(User $user, BudgetEnvelope $envelope, string $amount, ?string $memo = null): BudgetEnvelope
    {
        $amtDec = BigDecimal::of($amount)->toScale(4, RoundingMode::HalfUp);
        if (! $amtDec->isPositive()) {
            throw new FinoraDomainException(ErrorCode::INVALID_MONETARY_AMOUNT, 'Release amount must be greater than zero.', 422);
        }

        return DB::transaction(function () use ($user, $envelope, $amtDec, $memo): BudgetEnvelope {
            /** @var BudgetEnvelope $locked */
            $locked = BudgetEnvelope::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($envelope->id);

            $bal = BigDecimal::of($locked->current_balance)->toScale(4, RoundingMode::HalfUp);
            if ($amtDec->isGreaterThan($bal)) {
                throw new FinoraDomainException(
                    ErrorCode::VALIDATION_FAILED,
                    "INSUFFICIENT_ENVELOPE_BALANCE: Cannot release {$amtDec} (balance {$bal}).",
                    422,
                );
            }

            $locked->update(['current_balance' => $bal->minus($amtDec)->toScale(4, RoundingMode::HalfUp)->__toString()]);

            EnvelopeMovement::query()->create([
                'user_id' => $user->id,
                'budget_envelope_id' => $locked->id,
                'movement_type' => EnvelopeMovementType::RELEASE,
                'amount' => $amtDec->__toString(),
                'movement_date' => Carbon::today()->toDateString(),
                'memo' => $memo ?? 'Released back to Unallocated Pool',
            ]);

            return $locked->refresh()->load('category');
        });
    }
}
