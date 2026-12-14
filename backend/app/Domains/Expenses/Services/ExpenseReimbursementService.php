<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Services;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Expenses\Enums\SharedSplitStatus;
use App\Domains\Expenses\Models\ExpenseReimbursement;
use App\Domains\Expenses\Models\SharedExpenseSplit;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Services\ExchangeRateResolverService;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Reference\Models\Currency;
use App\Domains\Transactions\DTOs\CustomDomainTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\TransactionPostingService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Money\MoneyMathService;
use App\Shared\Money\MoneyValue;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class ExpenseReimbursementService
{
    public function __construct(
        private readonly TransactionPostingService $transactionPostingService,
        private readonly ExchangeRateResolverService $fxResolver,
        private readonly SystemLedgerProvisioner $ledgerProvisioner,
        private readonly MoneyMathService $moneyMath,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{transaction: Transaction, reimbursements: list<ExpenseReimbursement>, updated_splits: list<SharedExpenseSplit>}
     */
    public function recordReimbursement(User $user, array $data): array
    {
        /** @var FinancialAccount $receivingAccount */
        $receivingAccount = FinancialAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->findOrFail((int) $data['financial_account_id']);

        if ($receivingAccount->is_archived) {
            throw new FinoraDomainException(ErrorCode::ACCOUNT_ARCHIVED, 'Cannot receive reimbursement into an archived account.', 422);
        }

        /** @var list<array<string, mixed>> $allocations */
        $allocations = isset($data['allocations']) && is_array($data['allocations']) ? array_values($data['allocations']) : [];
        if ($allocations === []) {
            throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'At least one split allocation is required.', 422);
        }

        $receivedDate = (string) $data['received_date'];
        $currencyCode = $receivingAccount->currency_code;
        $nativeScale = (int) (Currency::query()->where('code', $currencyCode)->value('decimal_digits') ?? 2);
        $profile = $user->financialProfile;
        $baseCurrency = strtoupper($profile !== null ? $profile->base_currency_code : $currencyCode);
        $baseScale = (int) (Currency::query()->where('code', $baseCurrency)->value('decimal_digits') ?? 2);

        /** @var array{transaction: Transaction, reimbursements: list<ExpenseReimbursement>, updated_splits: list<SharedExpenseSplit>} $result */
        $result = DB::transaction(function () use (
            $user,
            $receivingAccount,
            $allocations,
            $receivedDate,
            $currencyCode,
            $nativeScale,
            $baseCurrency,
            $baseScale,
            $data,
        ): array {
            $totalAmountDec = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            $lockedSplits = [];
            $amounts = [];
            $participantNames = [];

            foreach ($allocations as $alloc) {
                $splitId = (int) $alloc['shared_expense_split_id'];
                /** @var SharedExpenseSplit $split */
                $split = SharedExpenseSplit::query()
                    ->withoutTenantScope()
                    ->with('transaction')
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->findOrFail($splitId);

                if (in_array($split->status, [SharedSplitStatus::SETTLED, SharedSplitStatus::FORGIVEN], true)) {
                    throw new FinoraDomainException(
                        ErrorCode::VALIDATION_FAILED,
                        "Split #{$split->id} ({$split->participant_name}) is already settled or forgiven.",
                        409,
                    );
                }

                if ($split->transaction->currency_code !== $currencyCode) {
                    throw new FinoraDomainException(
                        ErrorCode::CURRENCY_MISMATCH,
                        "Receiving account currency ({$currencyCode}) must match split currency ({$split->transaction->currency_code}).",
                        422,
                    );
                }

                $amtDec = BigDecimal::of((string) $alloc['amount'])->toScale(4, RoundingMode::HalfUp);
                if (! $amtDec->isPositive()) {
                    throw new FinoraDomainException(ErrorCode::INVALID_MONETARY_AMOUNT, 'Reimbursement amount must be greater than zero.', 422);
                }

                $remaining = BigDecimal::of($split->share_amount)
                    ->minus(BigDecimal::of($split->reimbursed_amount))
                    ->toScale(4, RoundingMode::HalfUp);

                if ($amtDec->isGreaterThan($remaining)) {
                    throw new FinoraDomainException(
                        ErrorCode::VALIDATION_FAILED,
                        "REIMBURSEMENT_EXCEEDS_RECEIVABLE: Amount {$amtDec} exceeds remaining receivable {$remaining} for {$split->participant_name}.",
                        422,
                        ['allocations' => ['Reimbursement amount exceeds remaining receivable.']],
                    );
                }

                $lockedSplits[] = $split;
                $amounts[] = $amtDec;
                $participantNames[$split->participant_name] = true;
                $totalAmountDec = $totalAmountDec->plus($amtDec)->toScale(4, RoundingMode::HalfUp);
            }

            if ($currencyCode === $baseCurrency) {
                $fxRate = '1.0000000000';
                $baseTotalStr = $totalAmountDec->__toString();
            } else {
                $resolvedFx = $this->fxResolver->resolve($user->id, $currencyCode, $baseCurrency, $receivedDate);
                $fxRate = $resolvedFx->rate;
                $baseTotalStr = $this->moneyMath->convert(
                    new MoneyValue($totalAmountDec->__toString(), $currencyCode, $nativeScale),
                    $baseCurrency,
                    $baseScale,
                    $fxRate,
                )->amount;
            }

            $weights = array_map(static fn (BigDecimal $a): string => $a->__toString(), $amounts);
            $allocatedBase = array_values(
                $this->moneyMath->allocateByWeights(new MoneyValue($baseTotalStr, $baseCurrency, $baseScale), $weights),
            );

            $receivableLedger = $this->ledgerProvisioner->getSystemAccount($user, SystemLedgerKey::SHARED_EXPENSE_RECEIVABLE);
            $namesLabel = implode(', ', array_keys($participantNames));
            $description = "Reimbursement from {$namesLabel}";

            $draft = new JournalPostingDraft(
                entryDate: $receivedDate,
                description: $description,
                sourceType: 'expense_reimbursement',
                sourceId: null,
                lines: [
                    new JournalLineDraft(
                        ledgerAccountId: $receivingAccount->ledger_account_id,
                        direction: NormalBalance::DEBIT,
                        nativeAmount: $totalAmountDec->__toString(),
                        currencyCode: $currencyCode,
                        fxRateOverride: $fxRate,
                        memo: $description,
                        baseAmountOverride: $baseTotalStr,
                    ),
                    new JournalLineDraft(
                        ledgerAccountId: $receivableLedger->id,
                        direction: NormalBalance::CREDIT,
                        nativeAmount: $totalAmountDec->__toString(),
                        currencyCode: $currencyCode,
                        fxRateOverride: $fxRate,
                        memo: "Settle shared expense receivable: {$namesLabel}",
                        baseAmountOverride: $baseTotalStr,
                    ),
                ],
            );

            $txn = $this->transactionPostingService->postCustomJournalTransaction(
                $user,
                new CustomDomainTransactionDto(
                    transactionType: TransactionType::REFUND,
                    financialAccountId: $receivingAccount->id,
                    transactionDate: $receivedDate,
                    amount: $totalAmountDec->__toString(),
                    description: $description,
                    journalDraft: $draft,
                    sourceModule: 'expense_reimbursement',
                    sourceRecordId: $lockedSplits[0]->id,
                    payee: $namesLabel,
                    notes: isset($data['notes']) ? (string) $data['notes'] : null,
                ),
            );

            $createdReimbursements = [];
            $updatedSplits = [];

            foreach ($lockedSplits as $idx => $split) {
                $amtDec = $amounts[$idx];
                $newReimbursed = BigDecimal::of($split->reimbursed_amount)->plus($amtDec)->toScale(4, RoundingMode::HalfUp);
                $shareDec = BigDecimal::of($split->share_amount)->toScale(4, RoundingMode::HalfUp);
                $nextStatus = $newReimbursed->isGreaterThanOrEqualTo($shareDec)
                    ? SharedSplitStatus::SETTLED
                    : SharedSplitStatus::PARTIAL;

                $split->update([
                    'reimbursed_amount' => $newReimbursed->__toString(),
                    'status' => $nextStatus,
                ]);

                /** @var ExpenseReimbursement $reimb */
                $reimb = ExpenseReimbursement::query()->create([
                    'user_id' => $user->id,
                    'shared_expense_split_id' => $split->id,
                    'transaction_id' => $txn->id,
                    'received_date' => $receivedDate,
                    'amount' => $amtDec->__toString(),
                    'base_amount' => $allocatedBase[$idx]->amount,
                    'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
                ]);

                $createdReimbursements[] = $reimb;
                $updatedSplits[] = $split->refresh();
            }

            return [
                'transaction' => $txn->refresh(),
                'reimbursements' => $createdReimbursements,
                'updated_splits' => $updatedSplits,
            ];
        });

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function receivablesSummary(User $user): array
    {
        $profile = $user->financialProfile;
        $baseCurrency = strtoupper($profile !== null ? $profile->base_currency_code : 'USD');

        $openSplits = SharedExpenseSplit::query()
            ->withoutTenantScope()
            ->with('transaction')
            ->where('user_id', $user->id)
            ->whereIn('status', [SharedSplitStatus::PENDING->value, SharedSplitStatus::PARTIAL->value])
            ->get();

        $totalOutstandingBase = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        /** @var array<string, array{participant_name: string, participant_contact: string|null, outstanding_native: BigDecimal, currency_code: string, open_splits_count: int}> $byContact */
        $byContact = [];

        foreach ($openSplits as $split) {
            $remNative = BigDecimal::of($split->share_amount)
                ->minus(BigDecimal::of($split->reimbursed_amount))
                ->toScale(4, RoundingMode::HalfUp);

            $ratio = BigDecimal::of($split->share_amount)->isPositive()
                ? $remNative->dividedBy(BigDecimal::of($split->share_amount), 8, RoundingMode::HalfUp)
                : BigDecimal::zero();
            $remBase = BigDecimal::of($split->base_share_amount)->multipliedBy($ratio)->toScale(4, RoundingMode::HalfUp);

            $totalOutstandingBase = $totalOutstandingBase->plus($remBase)->toScale(4, RoundingMode::HalfUp);

            $key = mb_strtolower(trim($split->participant_name)).'|'.$split->transaction->currency_code;
            if (! isset($byContact[$key])) {
                $byContact[$key] = [
                    'participant_name' => $split->participant_name,
                    'participant_contact' => $split->participant_contact,
                    'outstanding_native' => BigDecimal::zero()->toScale(4, RoundingMode::HalfUp),
                    'currency_code' => $split->transaction->currency_code,
                    'open_splits_count' => 0,
                ];
            }
            $byContact[$key]['outstanding_native'] = $byContact[$key]['outstanding_native']->plus($remNative)->toScale(4, RoundingMode::HalfUp);
            $byContact[$key]['open_splits_count']++;
        }

        $contacts = [];
        foreach ($byContact as $row) {
            $contacts[] = [
                'participant_name' => $row['participant_name'],
                'participant_contact' => $row['participant_contact'],
                'outstanding_amount' => $row['outstanding_native']->__toString(),
                'currency_code' => $row['currency_code'],
                'open_splits_count' => $row['open_splits_count'],
            ];
        }

        return [
            'base_currency_code' => $baseCurrency,
            'total_outstanding_base' => $totalOutstandingBase->__toString(),
            'open_splits_count' => $openSplits->count(),
            'by_contact' => $contacts,
        ];
    }
}
