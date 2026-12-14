<?php

declare(strict_types=1);

namespace App\Domains\Income\Services;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Domains\Income\DTOs\RecordIncomeDto;
use App\Domains\Income\Models\IncomeDeduction;
use App\Domains\Income\Models\IncomeRecord;
use App\Domains\Income\Models\IncomeSource;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Services\ExchangeRateResolverService;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Reference\Models\Currency;
use App\Domains\Transactions\DTOs\CustomDomainTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\TransactionMutationService;
use App\Domains\Transactions\Services\TransactionPostingService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Money\MoneyMathService;
use App\Shared\Money\MoneyValue;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class IncomePostingService
{
    public function __construct(
        private readonly TransactionPostingService $transactionPostingService,
        private readonly TransactionMutationService $transactionMutationService,
        private readonly ExchangeRateResolverService $fxResolver,
        private readonly SystemLedgerProvisioner $ledgerProvisioner,
        private readonly MoneyMathService $moneyMath,
    ) {}

    public function record(User $user, RecordIncomeDto $dto): IncomeRecord
    {
        /** @var IncomeSource $source */
        $source = IncomeSource::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->findOrFail($dto->incomeSourceId);

        /** @var FinancialAccount $depositAccount */
        $depositAccount = FinancialAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->findOrFail($dto->financialAccountId);

        if ($depositAccount->is_archived) {
            throw new FinoraDomainException(
                ErrorCode::ACCOUNT_ARCHIVED,
                'Cannot deposit income into an archived financial account.',
                422,
            );
        }

        $grossDec = BigDecimal::of($dto->grossAmount)->toScale(4, RoundingMode::HalfEven);
        if (! $grossDec->isPositive()) {
            throw new FinoraDomainException(
                ErrorCode::INVALID_MONETARY_AMOUNT,
                'Gross income amount must be greater than zero.',
                422,
            );
        }

        $totalDeductionsDec = BigDecimal::zero()->toScale(4, RoundingMode::HalfEven);
        $deductionAmounts = [];
        foreach ($dto->deductions as $ded) {
            $dedDec = BigDecimal::of($ded->amount)->toScale(4, RoundingMode::HalfEven);
            if (! $dedDec->isPositive()) {
                throw new FinoraDomainException(
                    ErrorCode::INVALID_MONETARY_AMOUNT,
                    "Deduction '{$ded->label}' must be greater than zero.",
                    422,
                );
            }
            $totalDeductionsDec = $totalDeductionsDec->plus($dedDec)->toScale(4, RoundingMode::HalfEven);
            $deductionAmounts[] = $dedDec;
        }

        $netDec = $grossDec->minus($totalDeductionsDec)->toScale(4, RoundingMode::HalfEven);
        if ($netDec->isNegative()) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Total deductions cannot exceed gross income amount.',
                422,
                ['deductions' => ['Total deductions exceed the gross amount.']],
            );
        }

        $currencyCode = $depositAccount->currency_code;
        $profile = $user->financialProfile;
        $baseCurrencyCode = strtoupper($profile !== null ? $profile->base_currency_code : $currencyCode);
        $nativeScale = (int) (Currency::query()->where('code', $currencyCode)->value('decimal_digits') ?? 2);
        $baseScale = (int) (Currency::query()->where('code', $baseCurrencyCode)->value('decimal_digits') ?? 2);

        if ($currencyCode === $baseCurrencyCode) {
            $fxRate = '1.0000000000';
            $baseGrossStr = $grossDec->__toString();
        } else {
            if ($dto->fxRateOverride !== null && BigDecimal::of($dto->fxRateOverride)->isPositive()) {
                $fxRate = BigDecimal::of($dto->fxRateOverride)->toScale(10, RoundingMode::HalfEven)->__toString();
            } else {
                $resolved = $this->fxResolver->resolve($user->id, $currencyCode, $baseCurrencyCode, $dto->receivedDate);
                $fxRate = $resolved->rate;
            }
            $converted = $this->moneyMath->convert(
                new MoneyValue($grossDec->__toString(), $currencyCode, $nativeScale),
                $baseCurrencyCode,
                $baseScale,
                $fxRate,
            );
            $baseGrossStr = $converted->amount;
        }

        // Allocate base_gross across [net, ...deductions] using Largest-Remainder so SUM(DR_base) === CR_base to 0.0000
        $weights = [];
        $hasNetWeight = $netDec->isPositive();
        if ($hasNetWeight) {
            $weights[] = $netDec->__toString();
        }
        foreach ($deductionAmounts as $dedDec) {
            $weights[] = $dedDec->__toString();
        }

        $allocatedBase = array_values(
            $this->moneyMath->allocateByWeights(
                new MoneyValue($baseGrossStr, $baseCurrencyCode, $baseScale),
                $weights,
            ),
        );
        $allocCursor = 0;
        $baseNetStr = $hasNetWeight ? $allocatedBase[$allocCursor++]->amount : '0.0000';

        // Resolve income ledger account
        $incomeCategoryId = $dto->categoryId ?? $source->default_category_id;
        $incomeLedgerAccountId = $this->resolveIncomeLedgerAccountId($user, $incomeCategoryId);

        $lines = [
            new JournalLineDraft(
                ledgerAccountId: $incomeLedgerAccountId,
                direction: NormalBalance::CREDIT,
                nativeAmount: $grossDec->__toString(),
                currencyCode: $currencyCode,
                fxRateOverride: $fxRate,
                memo: "Gross income: {$source->name}",
                baseAmountOverride: $baseGrossStr,
            ),
        ];

        if ($hasNetWeight) {
            $lines[] = new JournalLineDraft(
                ledgerAccountId: $depositAccount->ledger_account_id,
                direction: NormalBalance::DEBIT,
                nativeAmount: $netDec->__toString(),
                currencyCode: $currencyCode,
                fxRateOverride: $fxRate,
                memo: "Net deposit: {$source->name}",
                baseAmountOverride: $baseNetStr,
            );
        }

        $deductionPayloads = [];
        foreach ($dto->deductions as $idx => $ded) {
            $dedAmtStr = $deductionAmounts[$idx]->__toString();
            $dedBaseStr = $allocatedBase[$allocCursor++]->amount;

            $debitLedgerAccountId = $this->resolveDeductionLedgerAccountId(
                $user,
                $ded->expenseCategoryId,
                $ded->destinationAccountId,
                $currencyCode,
            );

            $lines[] = new JournalLineDraft(
                ledgerAccountId: $debitLedgerAccountId,
                direction: NormalBalance::DEBIT,
                nativeAmount: $dedAmtStr,
                currencyCode: $currencyCode,
                fxRateOverride: $fxRate,
                memo: "Deduction ({$ded->deductionType->value}): {$ded->label}",
                baseAmountOverride: $dedBaseStr,
            );

            $deductionPayloads[] = [
                'user_id' => $user->id,
                'deduction_type' => $ded->deductionType->value,
                'label' => $ded->label,
                'amount' => $dedAmtStr,
                'base_amount' => $dedBaseStr,
                'expense_category_id' => $ded->expenseCategoryId,
                'destination_account_id' => $ded->destinationAccountId,
            ];
        }

        $description = $source->payer_name !== null && $source->payer_name !== ''
            ? "{$source->name} — {$source->payer_name}"
            : $source->name;

        $draft = new JournalPostingDraft(
            entryDate: $dto->receivedDate,
            description: $description,
            sourceType: 'income_record',
            sourceId: $source->id,
            lines: $lines,
        );

        /** @var IncomeRecord $record */
        $record = DB::transaction(function () use (
            $user,
            $source,
            $depositAccount,
            $dto,
            $incomeCategoryId,
            $grossDec,
            $totalDeductionsDec,
            $netDec,
            $baseGrossStr,
            $baseNetStr,
            $currencyCode,
            $description,
            $draft,
            $deductionPayloads,
            $hasNetWeight,
        ): IncomeRecord {
            $txnAmount = $hasNetWeight ? $netDec->__toString() : $grossDec->__toString();

            $transaction = $this->transactionPostingService->postCustomJournalTransaction(
                $user,
                new CustomDomainTransactionDto(
                    transactionType: TransactionType::INCOME,
                    financialAccountId: $depositAccount->id,
                    transactionDate: $dto->receivedDate,
                    amount: $txnAmount,
                    description: $description,
                    journalDraft: $draft,
                    sourceModule: 'income',
                    sourceRecordId: $source->id,
                    categoryId: $incomeCategoryId,
                    payee: $source->payer_name,
                    notes: $dto->notes,
                    referenceNumber: $dto->referenceNumber,
                    tagIds: $dto->tagIds,
                ),
            );

            $recordAttributes = [
                'user_id' => $user->id,
                'income_source_id' => $source->id,
                'transaction_id' => $transaction->id,
                'received_date' => $dto->receivedDate,
                'pay_period_start' => $dto->payPeriodStart,
                'pay_period_end' => $dto->payPeriodEnd,
                'currency_code' => $currencyCode,
                'gross_amount' => $grossDec->__toString(),
                'total_deductions_amount' => $totalDeductionsDec->__toString(),
                'net_amount' => $netDec->__toString(),
                'base_gross_amount' => $baseGrossStr,
                'base_net_amount' => $baseNetStr,
                'reference_number' => $dto->referenceNumber,
                'notes' => $dto->notes,
            ];
            if ($dto->expectedIncomeId !== null) {
                $recordAttributes['expected_income_id'] = $dto->expectedIncomeId;
            }

            /** @var IncomeRecord $created */
            $created = IncomeRecord::query()->create($recordAttributes);

            foreach ($deductionPayloads as $row) {
                IncomeDeduction::query()->create([
                    ...$row,
                    'income_record_id' => $created->id,
                ]);
            }

            $transaction->forceFill(['source_record_id' => $created->id])->save();

            return $created;
        });

        return $record->load(['incomeSource', 'transaction.financialAccount', 'deductions.expenseCategory', 'deductions.destinationAccount']);
    }

    public function void(User $user, IncomeRecord $record, ?string $reason = null): IncomeRecord
    {
        $record->load('transaction');
        $this->transactionMutationService->void(
            $user,
            $record->transaction,
            $reason !== null && trim($reason) !== '' ? trim($reason) : 'Income record voided',
        );

        return $record->refresh()->load(['incomeSource', 'transaction.financialAccount', 'deductions.expenseCategory', 'deductions.destinationAccount']);
    }

    private function resolveIncomeLedgerAccountId(User $user, ?int $categoryId): int
    {
        if ($categoryId !== null) {
            /** @var Category|null $cat */
            $cat = Category::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('domain_type', CategoryDomainType::INCOME->value)
                ->find($categoryId);

            if ($cat !== null) {
                return $cat->ledger_account_id;
            }
        }

        /** @var Category|null $fallback */
        $fallback = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('domain_type', CategoryDomainType::INCOME->value)
            ->orderBy('id')
            ->first();

        if ($fallback !== null) {
            return $fallback->ledger_account_id;
        }

        return $this->ledgerProvisioner->getSystemAccount($user, SystemLedgerKey::REALIZED_CAPITAL_GAIN)->id;
    }

    private function resolveDeductionLedgerAccountId(
        User $user,
        ?int $expenseCategoryId,
        ?int $destinationAccountId,
        string $currencyCode,
    ): int {
        if ($destinationAccountId !== null) {
            /** @var FinancialAccount $dest */
            $dest = FinancialAccount::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->findOrFail($destinationAccountId);

            if ($dest->currency_code !== $currencyCode) {
                throw new FinoraDomainException(
                    ErrorCode::CURRENCY_MISMATCH,
                    "Deduction destination account '{$dest->name}' must match the income currency ({$currencyCode}).",
                    422,
                );
            }

            return $dest->ledger_account_id;
        }

        if ($expenseCategoryId !== null) {
            /** @var Category $cat */
            $cat = Category::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('domain_type', CategoryDomainType::EXPENSE->value)
                ->findOrFail($expenseCategoryId);

            return $cat->ledger_account_id;
        }

        /** @var Category|null $fallback */
        $fallback = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('domain_type', CategoryDomainType::EXPENSE->value)
            ->orderBy('id')
            ->first();

        if ($fallback !== null) {
            return $fallback->ledger_account_id;
        }

        return $this->ledgerProvisioner->getSystemAccount($user, SystemLedgerKey::TRANSFER_FEE_EXPENSE)->id;
    }
}
