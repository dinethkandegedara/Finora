<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Services;

use App\Domains\Accounts\DTOs\TransferDto;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Accounts\Services\AccountTransferService;
use App\Domains\Categories\DTOs\CategorizationCandidateDto;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Categories\Services\CategorizationRuleMatcherService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Services\ExchangeRateResolverService;
use App\Domains\Ledger\Services\LedgerPostingService;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Reference\Models\Currency;
use App\Domains\Transactions\DTOs\CreateTransactionDto;
use App\Domains\Transactions\DTOs\CustomDomainTransactionDto;
use App\Domains\Transactions\DTOs\TransactionSplitDto;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Events\TransactionPosted;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Models\TransactionRevision;
use App\Domains\Transactions\Models\TransactionSplit;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Money\MoneyMathService;
use App\Shared\Money\MoneyValue;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class TransactionPostingService
{
    public function __construct(
        private readonly LedgerPostingService $ledgerPosting,
        private readonly AccountTransferService $transferService,
        private readonly SystemLedgerProvisioner $ledgerProvisioner,
        private readonly ExchangeRateResolverService $fxResolver,
        private readonly MoneyMathService $moneyMath,
        private readonly CategorizationRuleMatcherService $ruleMatcher,
    ) {}

    public function create(User $user, CreateTransactionDto $dto): Transaction
    {
        $amount = MoneyMathService::normalizeDecimal($dto->amount, 4);
        if (BigDecimal::of($amount)->compareTo(BigDecimal::zero()) <= 0) {
            throw new FinoraDomainException(
                ErrorCode::INVALID_MONETARY_AMOUNT,
                'Transaction amount must be strictly positive.',
                422,
                ['amount' => ['Amount must be greater than zero.']],
            );
        }

        $transaction = DB::transaction(function () use ($user, $dto, $amount): Transaction {
            /** @var FinancialAccount|null $account */
            $account = FinancialAccount::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->find($dto->financialAccountId);

            if ($account === null) {
                throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Financial account not found.', 404);
            }
            if ($account->is_archived) {
                throw new FinoraDomainException(
                    ErrorCode::ACCOUNT_ARCHIVED,
                    'Cannot post transactions to an archived account.',
                    422,
                    ['financial_account_id' => ['Selected account is archived.']],
                );
            }

            $baseCurrencyRaw = $user->financialProfile()->value('base_currency_code');
            $baseCurrencyCode = is_string($baseCurrencyRaw) && strlen($baseCurrencyRaw) === 3 ? $baseCurrencyRaw : 'USD';

            $currencyScales = Currency::query()
                ->whereIn('code', array_values(array_unique([$account->currency_code, $baseCurrencyCode])))
                ->pluck('decimal_digits', 'code');
            $nativeScale = (int) ($currencyScales->get($account->currency_code) ?? 2);
            $baseScale = (int) ($currencyScales->get($baseCurrencyCode) ?? 2);

            $categoryId = $dto->categoryId;
            $tagIds = $dto->tagIds;

            // Optional auto-categorization when category omitted on non-split, non-transfer
            if (
                $dto->autoCategorize
                && ! $dto->isSplit
                && $categoryId === null
                && in_array($dto->transactionType, [TransactionType::INCOME, TransactionType::EXPENSE], true)
            ) {
                $match = $this->ruleMatcher->match(
                    $user,
                    new CategorizationCandidateDto(
                        description: $dto->description,
                        payee: $dto->payee,
                        amount: $amount,
                        financialAccountId: $account->id,
                        transactionType: $dto->transactionType->value,
                    ),
                    recordHits: true,
                );
                if ($match !== null) {
                    if ($match->assignCategoryId !== null) {
                        $categoryId = $match->assignCategoryId;
                    }
                    $tagIds = array_values(array_unique(array_merge($tagIds, $match->assignTagIds)));
                }
            }

            // 1. Transfer delegation
            if ($dto->transactionType === TransactionType::TRANSFER) {
                if ($dto->counterAccountId === null) {
                    throw new FinoraDomainException(
                        ErrorCode::VALIDATION_FAILED,
                        'A destination counter_account_id is required for transfers.',
                        422,
                        ['counter_account_id' => ['Destination account is required.']],
                    );
                }

                $transferResult = $this->transferService->transfer($user, new TransferDto(
                    fromAccountId: $account->id,
                    toAccountId: $dto->counterAccountId,
                    sourceAmount: $amount,
                    entryDate: $dto->transactionDate,
                    destinationAmount: $dto->destinationAmount,
                    fxRate: $dto->fxRateOverride,
                    feeAmount: $dto->feeAmount,
                    description: $dto->description,
                    memo: $dto->notes,
                ));

                $journalEntry = $transferResult['journal_entry'];
                $sourceLine = $journalEntry->lines->first(
                    fn ($l): bool => $l->ledger_account_id === $account->ledger_account_id,
                );
                $fxRate = $sourceLine !== null ? $sourceLine->fx_rate_to_base : '1.0000000000';
                $baseAmount = $sourceLine !== null ? $sourceLine->credit_base_amount : $amount;

                $txn = $this->persistTransactionRow(
                    user: $user,
                    journalEntryId: $journalEntry->id,
                    account: $account,
                    counterAccountId: $dto->counterAccountId,
                    categoryId: null,
                    parentTransactionId: null,
                    type: TransactionType::TRANSFER,
                    date: $dto->transactionDate,
                    amount: $amount,
                    baseCurrencyCode: $baseCurrencyCode,
                    fxRate: $fxRate,
                    baseAmount: $baseAmount,
                    payee: $dto->payee,
                    description: $dto->description,
                    notes: $dto->notes,
                    referenceNumber: $dto->referenceNumber,
                    isSplit: false,
                    importBatchId: $dto->importBatchId,
                    tagIds: $tagIds,
                );

                return $txn;
            }

            // Resolve FX rate & base_amount for non-transfer types
            $fx = $this->fxResolver->resolve(
                $user->id,
                $account->currency_code,
                $baseCurrencyCode,
                $dto->transactionDate,
                $dto->fxRateOverride,
            );
            $baseEquivalent = $this->moneyMath->convert(
                new MoneyValue($amount, $account->currency_code, $nativeScale),
                $baseCurrencyCode,
                $baseScale,
                $fx->rate,
            );

            // Validate parent_transaction_id on refund if supplied
            if ($dto->parentTransactionId !== null) {
                /** @var Transaction|null $parentTxn */
                $parentTxn = Transaction::query()
                    ->withoutTenantScope()
                    ->where('user_id', $user->id)
                    ->find($dto->parentTransactionId);

                if ($parentTxn === null) {
                    throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Parent transaction not found.', 404);
                }
                if ($dto->transactionType === TransactionType::REFUND && $parentTxn->transaction_type !== TransactionType::EXPENSE) {
                    throw new FinoraDomainException(
                        ErrorCode::VALIDATION_FAILED,
                        'Refunds can only be linked to an original expense transaction.',
                        422,
                        ['parent_transaction_id' => ['Parent transaction must be an expense.']],
                    );
                }
            }

            // 2. Multi-line Split Transaction
            if ($dto->isSplit) {
                return $this->postSplitTransaction(
                    user: $user,
                    dto: $dto,
                    account: $account,
                    amount: $amount,
                    baseCurrencyCode: $baseCurrencyCode,
                    baseScale: $baseScale,
                    fxRate: $fx->rate,
                    baseAmount: $baseEquivalent->amount,
                    tagIds: $tagIds,
                );
            }

            // 3. Standard single-line posting (income, expense, refund, adjustment, or standalone asset/liability/investment)
            $lines = $this->buildSingleJournalLines(
                user: $user,
                account: $account,
                type: $dto->transactionType,
                categoryId: $categoryId,
                amount: $amount,
                baseCurrencyCode: $baseCurrencyCode,
                fxRate: $fx->rate,
                baseAmount: $baseEquivalent->amount,
                adjustmentDirection: $dto->adjustmentDirection,
                memo: $dto->notes,
            );

            $journalEntry = $this->ledgerPosting->post(
                $user,
                new JournalPostingDraft(
                    entryDate: $dto->transactionDate,
                    description: $dto->description,
                    sourceType: 'transaction_'.$dto->transactionType->value,
                    sourceId: null,
                    lines: $lines,
                ),
            );

            return $this->persistTransactionRow(
                user: $user,
                journalEntryId: $journalEntry->id,
                account: $account,
                counterAccountId: null,
                categoryId: $dto->transactionType === TransactionType::ADJUSTMENT ? null : $categoryId,
                parentTransactionId: $dto->parentTransactionId,
                type: $dto->transactionType,
                date: $dto->transactionDate,
                amount: $amount,
                baseCurrencyCode: $baseCurrencyCode,
                fxRate: $fx->rate,
                baseAmount: $baseEquivalent->amount,
                payee: $dto->payee,
                description: $dto->description,
                notes: $dto->notes,
                referenceNumber: $dto->referenceNumber,
                isSplit: false,
                importBatchId: $dto->importBatchId,
                tagIds: $tagIds,
            );
        });

        event(new TransactionPosted($transaction));

        return $transaction->load(['financialAccount', 'counterAccount', 'category', 'tags', 'splits.category', 'splits.tags', 'journalEntry.lines']);
    }

    public function postCustomJournalTransaction(User $user, CustomDomainTransactionDto $dto): Transaction
    {
        $amount = MoneyMathService::normalizeDecimal($dto->amount, 4);
        if (BigDecimal::of($amount)->compareTo(BigDecimal::zero()) <= 0) {
            throw new FinoraDomainException(
                ErrorCode::INVALID_MONETARY_AMOUNT,
                'Transaction amount must be strictly positive.',
                422,
                ['amount' => ['Amount must be greater than zero.']],
            );
        }

        $transaction = DB::transaction(function () use ($user, $dto, $amount): Transaction {
            /** @var FinancialAccount|null $account */
            $account = FinancialAccount::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->find($dto->financialAccountId);

            if ($account === null) {
                throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Financial account not found.', 404);
            }
            if ($account->is_archived) {
                throw new FinoraDomainException(ErrorCode::ACCOUNT_ARCHIVED, 'Cannot post to an archived account.', 422);
            }

            $journalEntry = $this->ledgerPosting->post($user, $dto->journalDraft)->load('lines');

            $accountLines = $journalEntry->lines->filter(
                fn ($line): bool => $line->ledger_account_id === $account->ledger_account_id,
            );

            $touchedNative = BigDecimal::zero();
            $touchedBase = BigDecimal::zero();
            $fxRate = '1.0000000000';

            foreach ($accountLines as $line) {
                $touchedNative = $touchedNative
                    ->plus(BigDecimal::of($line->debit_native_amount))
                    ->plus(BigDecimal::of($line->credit_native_amount));
                $touchedBase = $touchedBase
                    ->plus(BigDecimal::of($line->debit_base_amount))
                    ->plus(BigDecimal::of($line->credit_base_amount));
                $fxRate = $line->fx_rate_to_base;
            }

            if ($touchedNative->compareTo(BigDecimal::of($amount)) !== 0) {
                throw new FinoraDomainException(
                    ErrorCode::LEDGER_UNBALANCED_ENTRY,
                    'Custom domain journal entry must touch the financial account for the exact transaction amount.',
                    422,
                );
            }

            $baseCurrencyRaw = $user->financialProfile()->value('base_currency_code');
            $baseCurrencyCode = is_string($baseCurrencyRaw) && strlen($baseCurrencyRaw) === 3 ? $baseCurrencyRaw : 'USD';

            $txn = $this->persistTransactionRow(
                user: $user,
                journalEntryId: $journalEntry->id,
                account: $account,
                counterAccountId: null,
                categoryId: $dto->categoryId,
                parentTransactionId: null,
                type: $dto->transactionType,
                date: $dto->transactionDate,
                amount: $amount,
                baseCurrencyCode: $baseCurrencyCode,
                fxRate: $fxRate,
                baseAmount: (string) $touchedBase->toScale(4, RoundingMode::HalfUp),
                payee: $dto->payee,
                description: $dto->description,
                notes: $dto->notes,
                referenceNumber: $dto->referenceNumber,
                isSplit: false,
                importBatchId: null,
                tagIds: $dto->tagIds,
            );

            $txn->forceFill([
                'source_module' => $dto->sourceModule,
                'source_record_id' => $dto->sourceRecordId,
            ])->save();

            return $txn->refresh();
        });

        event(new TransactionPosted($transaction));

        return $transaction->load(['financialAccount', 'category', 'tags', 'journalEntry.lines']);
    }

    public static function computeFingerprint(
        int $userId,
        int $accountId,
        string $date,
        string $amount,
        string $type,
        string $text,
    ): string {
        $normalizedAmount = MoneyMathService::normalizeDecimal($amount, 4);
        $normalizedText = preg_replace('/\s+/', ' ', mb_strtolower(trim($text))) ?? '';
        $raw = implode('|', [$userId, $accountId, $date, $normalizedAmount, $type, $normalizedText]);

        return hash('sha256', $raw);
    }

    /**
     * @return list<JournalLineDraft>
     */
    public function buildSingleJournalLines(
        User $user,
        FinancialAccount $account,
        TransactionType $type,
        ?int $categoryId,
        string $amount,
        string $baseCurrencyCode,
        string $fxRate,
        string $baseAmount,
        ?string $adjustmentDirection,
        ?string $memo,
    ): array {
        if ($type === TransactionType::ADJUSTMENT) {
            $equity = $this->ledgerProvisioner->getSystemAccount($user, SystemLedgerKey::RECONCILIATION_ADJUSTMENT_EQUITY);
            $dir = $adjustmentDirection === 'decrease' ? 'decrease' : 'increase';
            $isAsset = $account->account_type->ledgerAccountType() === LedgerAccountType::ASSET;
            $debitAccount = ($isAsset && $dir === 'increase') || (! $isAsset && $dir === 'decrease');

            return [
                new JournalLineDraft(
                    ledgerAccountId: $account->ledger_account_id,
                    direction: $debitAccount ? NormalBalance::DEBIT : NormalBalance::CREDIT,
                    nativeAmount: $amount,
                    currencyCode: $account->currency_code,
                    fxRateOverride: $fxRate,
                    memo: $memo ?? 'Balance adjustment',
                    baseAmountOverride: $baseAmount,
                ),
                new JournalLineDraft(
                    ledgerAccountId: $equity->id,
                    direction: $debitAccount ? NormalBalance::CREDIT : NormalBalance::DEBIT,
                    nativeAmount: $baseAmount,
                    currencyCode: $baseCurrencyCode,
                    fxRateOverride: '1.0000000000',
                    memo: 'Balance adjustment offset',
                    baseAmountOverride: $baseAmount,
                ),
            ];
        }

        $expectedDomain = $this->expectedCategoryDomain($type);
        $category = $this->validateCategoryForDomain($user, $categoryId, $expectedDomain);

        $accountDebited = match ($type) {
            TransactionType::INCOME,
            TransactionType::REFUND,
            TransactionType::DEBT_RECEIPT,
            TransactionType::ASSET_DISPOSAL,
            TransactionType::INVESTMENT_SELL,
            TransactionType::INVESTMENT_INCOME => true,
            default => false,
        };

        return [
            new JournalLineDraft(
                ledgerAccountId: $account->ledger_account_id,
                direction: $accountDebited ? NormalBalance::DEBIT : NormalBalance::CREDIT,
                nativeAmount: $amount,
                currencyCode: $account->currency_code,
                fxRateOverride: $fxRate,
                memo: $memo,
                baseAmountOverride: $baseAmount,
            ),
            new JournalLineDraft(
                ledgerAccountId: $category->ledger_account_id,
                direction: $accountDebited ? NormalBalance::CREDIT : NormalBalance::DEBIT,
                nativeAmount: $baseAmount,
                currencyCode: $baseCurrencyCode,
                fxRateOverride: '1.0000000000',
                memo: $memo,
                baseAmountOverride: $baseAmount,
            ),
        ];
    }

    /**
     * @param  list<int>  $tagIds
     */
    private function postSplitTransaction(
        User $user,
        CreateTransactionDto $dto,
        FinancialAccount $account,
        string $amount,
        string $baseCurrencyCode,
        int $baseScale,
        string $fxRate,
        string $baseAmount,
        array $tagIds,
    ): Transaction {
        if (! in_array($dto->transactionType, [TransactionType::EXPENSE, TransactionType::INCOME, TransactionType::REFUND], true)) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Split transactions are supported for expense, income, and refund types.',
                422,
            );
        }

        if (count($dto->splits) < 2) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Split transactions require at least 2 split lines.',
                422,
                ['splits' => ['At least 2 split lines are required.']],
            );
        }

        $expectedDomain = $this->expectedCategoryDomain($dto->transactionType);
        $splitSum = BigDecimal::zero();
        $normalizedSplits = [];
        $weights = [];

        foreach ($dto->splits as $idx => $splitDto) {
            $splitAmt = MoneyMathService::normalizeDecimal($splitDto->amount, 4);
            if (BigDecimal::of($splitAmt)->compareTo(BigDecimal::zero()) <= 0) {
                throw new FinoraDomainException(
                    ErrorCode::INVALID_MONETARY_AMOUNT,
                    'Every split amount must be strictly positive.',
                    422,
                    ["splits.{$idx}.amount" => ['Split amount must be greater than zero.']],
                );
            }

            $category = $this->validateCategoryForDomain($user, $splitDto->categoryId, $expectedDomain, "splits.{$idx}.category_id");
            $splitSum = $splitSum->plus(BigDecimal::of($splitAmt));
            $weights[$idx] = $splitAmt;
            $normalizedSplits[] = [
                'dto' => $splitDto,
                'category' => $category,
                'amount' => $splitAmt,
            ];
        }

        $targetDec = BigDecimal::of($amount);
        if ($splitSum->compareTo($targetDec) !== 0) {
            $diff = (string) $targetDec->minus($splitSum)->toScale(4, RoundingMode::HalfUp);
            throw new FinoraDomainException(
                ErrorCode::SPLIT_SUM_MISMATCH,
                sprintf('Split lines sum to %s, which differs from transaction total %s by %s.', (string) $splitSum->toScale(4, RoundingMode::HalfUp), $amount, $diff),
                422,
                ['splits' => ["Remaining difference: {$diff}"]],
            );
        }

        // Largest-Remainder proportional base-currency allocation -> SUM(splits.base_amount) === $baseAmount
        $allocatedBase = $this->moneyMath->allocateByWeights(
            new MoneyValue($baseAmount, $baseCurrencyCode, $baseScale),
            $weights,
        );

        $accountDebited = in_array($dto->transactionType, [TransactionType::INCOME, TransactionType::REFUND], true);

        $journalLines = [
            new JournalLineDraft(
                ledgerAccountId: $account->ledger_account_id,
                direction: $accountDebited ? NormalBalance::DEBIT : NormalBalance::CREDIT,
                nativeAmount: $amount,
                currencyCode: $account->currency_code,
                fxRateOverride: $fxRate,
                memo: $dto->notes,
                baseAmountOverride: $baseAmount,
            ),
        ];

        foreach ($normalizedSplits as $idx => $row) {
            /** @var Category $cat */
            $cat = $row['category'];
            /** @var TransactionSplitDto $sDto */
            $sDto = $row['dto'];
            $splitBase = $allocatedBase[$idx]->amount;

            $journalLines[] = new JournalLineDraft(
                ledgerAccountId: $cat->ledger_account_id,
                direction: $accountDebited ? NormalBalance::CREDIT : NormalBalance::DEBIT,
                nativeAmount: $splitBase,
                currencyCode: $baseCurrencyCode,
                fxRateOverride: '1.0000000000',
                memo: $sDto->memo ?? $dto->description,
                baseAmountOverride: $splitBase,
            );
        }

        $journalEntry = $this->ledgerPosting->post(
            $user,
            new JournalPostingDraft(
                entryDate: $dto->transactionDate,
                description: $dto->description,
                sourceType: 'transaction_'.$dto->transactionType->value,
                sourceId: null,
                lines: $journalLines,
            ),
        );

        $txn = $this->persistTransactionRow(
            user: $user,
            journalEntryId: $journalEntry->id,
            account: $account,
            counterAccountId: null,
            categoryId: null,
            parentTransactionId: $dto->parentTransactionId,
            type: $dto->transactionType,
            date: $dto->transactionDate,
            amount: $amount,
            baseCurrencyCode: $baseCurrencyCode,
            fxRate: $fxRate,
            baseAmount: $baseAmount,
            payee: $dto->payee,
            description: $dto->description,
            notes: $dto->notes,
            referenceNumber: $dto->referenceNumber,
            isSplit: true,
            importBatchId: $dto->importBatchId,
            tagIds: $tagIds,
        );

        foreach ($normalizedSplits as $idx => $row) {
            /** @var TransactionSplitDto $sDto */
            $sDto = $row['dto'];
            /** @var Category $cat */
            $cat = $row['category'];

            $split = TransactionSplit::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'transaction_id' => $txn->id,
                'category_id' => $cat->id,
                'amount' => $row['amount'],
                'base_amount' => $allocatedBase[$idx]->amount,
                'memo' => $sDto->memo,
                'sort_order' => $idx,
            ]);

            if ($sDto->tagIds !== []) {
                $split->syncUserTags($user, $sDto->tagIds);
            }
        }

        return $txn;
    }

    /**
     * @param  list<int>  $tagIds
     */
    private function persistTransactionRow(
        User $user,
        int $journalEntryId,
        FinancialAccount $account,
        ?int $counterAccountId,
        ?int $categoryId,
        ?int $parentTransactionId,
        TransactionType $type,
        string $date,
        string $amount,
        string $baseCurrencyCode,
        string $fxRate,
        string $baseAmount,
        ?string $payee,
        string $description,
        ?string $notes,
        ?string $referenceNumber,
        bool $isSplit,
        ?int $importBatchId,
        array $tagIds,
    ): Transaction {
        $fingerprint = self::computeFingerprint(
            $user->id,
            $account->id,
            $date,
            $amount,
            $type->value,
            $payee ?? $description,
        );

        $txn = Transaction::query()->withoutTenantScope()->create([
            'user_id' => $user->id,
            'journal_entry_id' => $journalEntryId,
            'financial_account_id' => $account->id,
            'counter_account_id' => $counterAccountId,
            'category_id' => $categoryId,
            'parent_transaction_id' => $parentTransactionId,
            'transaction_type' => $type,
            'status' => TransactionStatus::POSTED,
            'transaction_date' => $date,
            'currency_code' => $account->currency_code,
            'amount' => $amount,
            'base_currency_code' => $baseCurrencyCode,
            'fx_rate_to_base' => $fxRate,
            'base_amount' => $baseAmount,
            'payee' => $payee !== null && trim($payee) !== '' ? trim($payee) : null,
            'description' => trim($description),
            'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            'reference_number' => $referenceNumber !== null && trim($referenceNumber) !== '' ? trim($referenceNumber) : null,
            'is_split' => $isSplit,
            'is_reconciled' => false,
            'duplicate_fingerprint' => $fingerprint,
            'import_batch_id' => $importBatchId,
        ]);

        if ($tagIds !== []) {
            $txn->syncUserTags($user, $tagIds);
        }

        TransactionRevision::query()->withoutTenantScope()->create([
            'user_id' => $user->id,
            'transaction_id' => $txn->id,
            'revision_number' => 1,
            'action' => 'created',
            'previous_journal_entry_id' => null,
            'new_journal_entry_id' => $journalEntryId,
            'snapshot_before' => null,
            'snapshot_after' => [
                'transaction_type' => $type->value,
                'financial_account_id' => $account->id,
                'counter_account_id' => $counterAccountId,
                'category_id' => $categoryId,
                'transaction_date' => $date,
                'amount' => $amount,
                'base_amount' => $baseAmount,
                'description' => $txn->description,
                'is_split' => $isSplit,
            ],
            'change_reason' => null,
            'created_at' => now(),
        ]);

        return $txn;
    }

    public function expectedCategoryDomain(TransactionType $type): CategoryDomainType
    {
        return match ($type) {
            TransactionType::INCOME, TransactionType::INVESTMENT_INCOME => CategoryDomainType::INCOME,
            TransactionType::EXPENSE, TransactionType::REFUND => CategoryDomainType::EXPENSE,
            TransactionType::DEBT_RECEIPT, TransactionType::DEBT_REPAYMENT => CategoryDomainType::LIABILITY,
            TransactionType::ASSET_PURCHASE,
            TransactionType::ASSET_DISPOSAL,
            TransactionType::INVESTMENT_BUY,
            TransactionType::INVESTMENT_SELL => CategoryDomainType::ASSET,
            default => CategoryDomainType::EXPENSE,
        };
    }

    public function validateCategoryForDomain(
        User $user,
        ?int $categoryId,
        CategoryDomainType $expectedDomain,
        string $errorField = 'category_id',
    ): Category {
        if ($categoryId === null) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Category is required for this transaction type.',
                422,
                [$errorField => ['A category is required.']],
            );
        }

        /** @var Category|null $category */
        $category = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->find($categoryId);

        if ($category === null) {
            throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Category not found.', 404);
        }
        if ($category->is_archived) {
            throw new FinoraDomainException(
                ErrorCode::CATEGORY_ARCHIVED,
                'Cannot post to an archived category.',
                422,
                [$errorField => ['Selected category is archived.']],
            );
        }
        if ($category->domain_type !== $expectedDomain) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                sprintf('Category must belong to the %s domain.', $expectedDomain->value),
                422,
                [$errorField => ["Category must have domain_type = {$expectedDomain->value}."]],
            );
        }

        return $category;
    }
}
