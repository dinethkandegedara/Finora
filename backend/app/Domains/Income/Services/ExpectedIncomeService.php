<?php

declare(strict_types=1);

namespace App\Domains\Income\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Income\DTOs\IncomeDeductionDto;
use App\Domains\Income\DTOs\RecordIncomeDto;
use App\Domains\Income\Enums\DeductionType;
use App\Domains\Income\Enums\ExpectedIncomeStatus;
use App\Domains\Income\Models\ExpectedIncome;
use App\Domains\Income\Models\IncomeRecord;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class ExpectedIncomeService
{
    public function __construct(
        private readonly IncomePostingService $incomePostingService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{expected_income: ExpectedIncome, income_record: IncomeRecord}
     */
    public function receive(User $user, ExpectedIncome $expected, array $data): array
    {
        if ($expected->status === ExpectedIncomeStatus::CANCELLED) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Cannot record a receipt against a cancelled expected income.',
                422,
            );
        }

        $deductions = [];
        if (isset($data['deductions']) && is_array($data['deductions'])) {
            foreach ($data['deductions'] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $deductions[] = new IncomeDeductionDto(
                    deductionType: DeductionType::from((string) $row['deduction_type']),
                    label: (string) $row['label'],
                    amount: (string) $row['amount'],
                    expenseCategoryId: isset($row['expense_category_id']) ? (int) $row['expense_category_id'] : null,
                    destinationAccountId: isset($row['destination_account_id']) ? (int) $row['destination_account_id'] : null,
                );
            }
        }

        /** @var array{expected_income: ExpectedIncome, income_record: IncomeRecord} $result */
        $result = DB::transaction(function () use ($user, $expected, $data, $deductions): array {
            /** @var ExpectedIncome $locked */
            $locked = ExpectedIncome::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($expected->id);

            $record = $this->incomePostingService->record($user, new RecordIncomeDto(
                incomeSourceId: $locked->income_source_id,
                financialAccountId: (int) $data['financial_account_id'],
                receivedDate: (string) $data['received_date'],
                grossAmount: (string) $data['gross_amount'],
                categoryId: isset($data['category_id']) ? (int) $data['category_id'] : null,
                payPeriodStart: isset($data['pay_period_start']) ? (string) $data['pay_period_start'] : null,
                payPeriodEnd: isset($data['pay_period_end']) ? (string) $data['pay_period_end'] : null,
                fxRateOverride: isset($data['fx_rate_override']) ? (string) $data['fx_rate_override'] : null,
                referenceNumber: isset($data['reference_number']) ? (string) $data['reference_number'] : null,
                notes: isset($data['notes']) ? (string) $data['notes'] : null,
                expectedIncomeId: $locked->id,
                deductions: $deductions,
            ));

            $this->recalculateReceivedProgress($locked);

            return [
                'expected_income' => $locked->refresh()->load(['incomeSource', 'incomeRecords']),
                'income_record' => $record,
            ];
        });

        return $result;
    }

    public function matchExistingRecord(User $user, ExpectedIncome $expected, int $incomeRecordId): ExpectedIncome
    {
        if ($expected->status === ExpectedIncomeStatus::CANCELLED) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Cannot match a deposit to a cancelled expected income.',
                422,
            );
        }

        return DB::transaction(function () use ($user, $expected, $incomeRecordId): ExpectedIncome {
            /** @var ExpectedIncome $locked */
            $locked = ExpectedIncome::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($expected->id);

            /** @var IncomeRecord $record */
            $record = IncomeRecord::query()
                ->withoutTenantScope()
                ->with('transaction')
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($incomeRecordId);

            if ($record->transaction->status === TransactionStatus::VOIDED) {
                throw new FinoraDomainException(
                    ErrorCode::TRANSACTION_ALREADY_VOIDED,
                    'Cannot match a voided income record.',
                    422,
                );
            }

            if ($record->expected_income_id !== null && $record->expected_income_id !== $locked->id) {
                throw new FinoraDomainException(
                    ErrorCode::VALIDATION_FAILED,
                    'This income record is already matched to another expected income.',
                    422,
                );
            }

            if ($record->currency_code !== $locked->currency_code) {
                throw new FinoraDomainException(
                    ErrorCode::CURRENCY_MISMATCH,
                    "Income record currency ({$record->currency_code}) must match expected income currency ({$locked->currency_code}).",
                    422,
                );
            }

            $record->forceFill(['expected_income_id' => $locked->id])->save();
            $this->recalculateReceivedProgress($locked);

            return $locked->refresh()->load(['incomeSource', 'incomeRecords']);
        });
    }

    public function recalculateReceivedProgress(ExpectedIncome $expected): void
    {
        $records = IncomeRecord::query()
            ->withoutTenantScope()
            ->where('expected_income_id', $expected->id)
            ->whereHas('transaction', static function ($q): void {
                $q->where('status', TransactionStatus::POSTED->value);
            })
            ->get();

        $receivedDec = BigDecimal::zero()->toScale(4, RoundingMode::HalfEven);
        foreach ($records as $rec) {
            $receivedDec = $receivedDec->plus(BigDecimal::of($rec->net_amount))->toScale(4, RoundingMode::HalfEven);
        }

        $expectedNetDec = BigDecimal::of($expected->expected_net_amount)->toScale(4, RoundingMode::HalfEven);
        $nextStatus = ExpectedIncomeStatus::EXPECTED;
        if ($receivedDec->isGreaterThanOrEqualTo($expectedNetDec) && $receivedDec->isPositive()) {
            $nextStatus = ExpectedIncomeStatus::RECEIVED;
        } elseif ($receivedDec->isPositive()) {
            $nextStatus = ExpectedIncomeStatus::PARTIALLY_RECEIVED;
        }

        $expected->forceFill([
            'received_net_amount' => $receivedDec->__toString(),
            'status' => $nextStatus,
        ])->save();
    }
}
