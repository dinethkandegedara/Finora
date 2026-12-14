<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Services;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Services\ExchangeRateResolverService;
use App\Domains\Ledger\Services\LedgerReversalService;
use App\Domains\Reference\Models\Currency;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Models\TransactionRevision;
use App\Domains\Transactions\Models\TransactionSplit;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Money\MoneyMathService;
use App\Shared\Money\MoneyValue;
use App\Shared\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class TransactionMutationService
{
    public function __construct(
        private readonly TransactionPostingService $postingService,
        private readonly LedgerReversalService $reversalService,
        private readonly ExchangeRateResolverService $fxResolver,
        private readonly MoneyMathService $moneyMath,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, Transaction $transaction, array $data): Transaction
    {
        if ($transaction->status === TransactionStatus::VOIDED) {
            throw new FinoraDomainException(
                ErrorCode::TRANSACTION_ALREADY_VOIDED,
                'Voided transactions cannot be edited.',
                409,
            );
        }

        $monetaryKeys = [
            'amount',
            'transaction_date',
            'financial_account_id',
            'category_id',
            'is_split',
            'splits',
            'fx_rate_override',
            'adjustment_direction',
        ];

        $hasMonetaryChange = false;
        foreach ($monetaryKeys as $key) {
            if (array_key_exists($key, $data)) {
                $hasMonetaryChange = true;
                break;
            }
        }

        $confirmReconciled = (bool) ($data['confirm_reconciled_override'] ?? false);
        if ($hasMonetaryChange && $transaction->is_reconciled && ! $confirmReconciled) {
            throw new FinoraDomainException(
                ErrorCode::RECONCILED_TRANSACTION_LOCKED,
                'This transaction has been reconciled. Pass confirm_reconciled_override=true to modify monetary fields.',
                422,
                ['confirm_reconciled_override' => ['Explicit confirmation is required to edit a reconciled transaction.']],
            );
        }

        $changeReason = isset($data['change_reason']) && is_string($data['change_reason']) && trim($data['change_reason']) !== ''
            ? trim($data['change_reason'])
            : 'Transaction edited';

        $updated = DB::transaction(function () use ($user, $transaction, $data, $hasMonetaryChange, $changeReason): Transaction {
            /** @var Transaction $locked */
            $locked = Transaction::query()
                ->withoutTenantScope()
                ->with(['splits', 'tags'])
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            $snapshotBefore = $this->snapshot($locked);
            $prevJournalId = $locked->journal_entry_id;
            $newJournalId = $prevJournalId;

            $newDescription = isset($data['description']) && is_string($data['description'])
                ? trim($data['description'])
                : $locked->description;
            $newPayee = array_key_exists('payee', $data)
                ? (is_string($data['payee']) && trim($data['payee']) !== '' ? trim($data['payee']) : null)
                : $locked->payee;
            $newNotes = array_key_exists('notes', $data)
                ? (is_string($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null)
                : $locked->notes;
            $newRef = array_key_exists('reference_number', $data)
                ? (is_string($data['reference_number']) && trim($data['reference_number']) !== '' ? trim($data['reference_number']) : null)
                : $locked->reference_number;

            if (! $hasMonetaryChange) {
                $locked->forceFill([
                    'description' => $newDescription,
                    'payee' => $newPayee,
                    'notes' => $newNotes,
                    'reference_number' => $newRef,
                ])->save();
            } else {
                if ($locked->transaction_type === TransactionType::TRANSFER) {
                    throw new FinoraDomainException(
                        ErrorCode::VALIDATION_FAILED,
                        'To change transfer amounts or accounts, void this transfer and create a new one.',
                        422,
                    );
                }

                $newAccountId = isset($data['financial_account_id'])
                    ? (int) $data['financial_account_id']
                    : $locked->financial_account_id;
                /** @var FinancialAccount|null $account */
                $account = FinancialAccount::query()
                    ->withoutTenantScope()
                    ->where('user_id', $user->id)
                    ->find($newAccountId);

                if ($account === null) {
                    throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Financial account not found.', 404);
                }
                if ($account->is_archived) {
                    throw new FinoraDomainException(ErrorCode::ACCOUNT_ARCHIVED, 'Cannot move transaction to an archived account.', 422);
                }

                $newDate = isset($data['transaction_date']) && is_string($data['transaction_date'])
                    ? $data['transaction_date']
                    : $locked->transaction_date->toDateString();
                $newAmount = isset($data['amount'])
                    ? MoneyMathService::normalizeDecimal((string) $data['amount'], 4)
                    : $locked->amount;

                if (BigDecimal::of($newAmount)->compareTo(BigDecimal::zero()) <= 0) {
                    throw new FinoraDomainException(ErrorCode::INVALID_MONETARY_AMOUNT, 'Amount must be strictly positive.', 422);
                }

                $baseCurrencyRaw = $user->financialProfile()->value('base_currency_code');
                $baseCurrencyCode = is_string($baseCurrencyRaw) && strlen($baseCurrencyRaw) === 3 ? $baseCurrencyRaw : 'USD';
                $scales = Currency::query()
                    ->whereIn('code', array_values(array_unique([$account->currency_code, $baseCurrencyCode])))
                    ->pluck('decimal_digits', 'code');
                $nativeScale = (int) ($scales->get($account->currency_code) ?? 2);
                $baseScale = (int) ($scales->get($baseCurrencyCode) ?? 2);

                $fxOverride = isset($data['fx_rate_override']) && is_string($data['fx_rate_override']) && trim($data['fx_rate_override']) !== ''
                    ? trim($data['fx_rate_override'])
                    : null;

                $fx = $this->fxResolver->resolve($user->id, $account->currency_code, $baseCurrencyCode, $newDate, $fxOverride);
                $baseEquivalent = $this->moneyMath->convert(
                    new MoneyValue($newAmount, $account->currency_code, $nativeScale),
                    $baseCurrencyCode,
                    $baseScale,
                    $fx->rate,
                );

                $newIsSplit = array_key_exists('is_split', $data) ? (bool) $data['is_split'] : $locked->is_split;
                $newCategoryId = array_key_exists('category_id', $data)
                    ? ($data['category_id'] !== null ? (int) $data['category_id'] : null)
                    : $locked->category_id;

                $splitRowsToInsert = [];

                if ($newIsSplit) {
                    $rawSplits = isset($data['splits']) && is_array($data['splits']) ? $data['splits'] : [];
                    if (count($rawSplits) < 2) {
                        throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Split transactions require at least 2 split lines.', 422);
                    }

                    $expectedDomain = $this->postingService->expectedCategoryDomain($locked->transaction_type);
                    $splitSum = BigDecimal::zero();
                    $weights = [];
                    $prepared = [];

                    foreach ($rawSplits as $idx => $sRow) {
                        if (! is_array($sRow)) {
                            continue;
                        }
                        $sAmt = MoneyMathService::normalizeDecimal((string) ($sRow['amount'] ?? '0'), 4);
                        if (BigDecimal::of($sAmt)->compareTo(BigDecimal::zero()) <= 0) {
                            throw new FinoraDomainException(ErrorCode::INVALID_MONETARY_AMOUNT, 'Split amount must be positive.', 422);
                        }
                        $cat = $this->postingService->validateCategoryForDomain($user, isset($sRow['category_id']) ? (int) $sRow['category_id'] : null, $expectedDomain, "splits.{$idx}.category_id");
                        $splitSum = $splitSum->plus(BigDecimal::of($sAmt));
                        $weights[$idx] = $sAmt;
                        $prepared[] = [
                            'category' => $cat,
                            'amount' => $sAmt,
                            'memo' => isset($sRow['memo']) && is_string($sRow['memo']) ? $sRow['memo'] : null,
                            'tag_ids' => isset($sRow['tag_ids']) && is_array($sRow['tag_ids'])
                                ? array_values(array_map(intval(...), $sRow['tag_ids']))
                                : [],
                        ];
                    }

                    if ($splitSum->compareTo(BigDecimal::of($newAmount)) !== 0) {
                        $diff = (string) BigDecimal::of($newAmount)->minus($splitSum)->toScale(4, RoundingMode::HalfUp);
                        throw new FinoraDomainException(ErrorCode::SPLIT_SUM_MISMATCH, "Split lines differ from total by {$diff}.", 422);
                    }

                    $allocatedBase = $this->moneyMath->allocateByWeights(
                        new MoneyValue($baseEquivalent->amount, $baseCurrencyCode, $baseScale),
                        $weights,
                    );

                    $accountDebited = in_array($locked->transaction_type, [TransactionType::INCOME, TransactionType::REFUND], true);
                    $lines = [
                        new JournalLineDraft(
                            ledgerAccountId: $account->ledger_account_id,
                            direction: $accountDebited ? NormalBalance::DEBIT : NormalBalance::CREDIT,
                            nativeAmount: $newAmount,
                            currencyCode: $account->currency_code,
                            fxRateOverride: $fx->rate,
                            memo: $newNotes,
                            baseAmountOverride: $baseEquivalent->amount,
                        ),
                    ];

                    foreach ($prepared as $idx => $p) {
                        /** @var Category $cat */
                        $cat = $p['category'];
                        $splitBase = $allocatedBase[$idx]->amount;
                        $lines[] = new JournalLineDraft(
                            ledgerAccountId: $cat->ledger_account_id,
                            direction: $accountDebited ? NormalBalance::CREDIT : NormalBalance::DEBIT,
                            nativeAmount: $splitBase,
                            currencyCode: $baseCurrencyCode,
                            fxRateOverride: '1.0000000000',
                            memo: $p['memo'] ?? $newDescription,
                            baseAmountOverride: $splitBase,
                        );
                        $splitRowsToInsert[] = [
                            'category_id' => $cat->id,
                            'amount' => $p['amount'],
                            'base_amount' => $splitBase,
                            'memo' => $p['memo'],
                            'sort_order' => $idx,
                            'tag_ids' => $p['tag_ids'],
                        ];
                    }
                    $newCategoryId = null;
                } else {
                    $lines = $this->postingService->buildSingleJournalLines(
                        user: $user,
                        account: $account,
                        type: $locked->transaction_type,
                        categoryId: $newCategoryId,
                        amount: $newAmount,
                        baseCurrencyCode: $baseCurrencyCode,
                        fxRate: $fx->rate,
                        baseAmount: $baseEquivalent->amount,
                        adjustmentDirection: isset($data['adjustment_direction']) && is_string($data['adjustment_direction']) ? $data['adjustment_direction'] : null,
                        memo: $newNotes,
                    );
                }

                /** @var JournalEntry $oldJournal */
                $oldJournal = JournalEntry::query()->withoutTenantScope()->findOrFail($locked->journal_entry_id);
                $replaced = $this->reversalService->reverseAndReplace(
                    $user,
                    $oldJournal,
                    new JournalPostingDraft(
                        entryDate: $newDate,
                        description: $newDescription,
                        sourceType: 'transaction_'.$locked->transaction_type->value,
                        sourceId: $locked->id,
                        lines: $lines,
                    ),
                    $changeReason,
                );

                $newJournalId = $replaced['replacement']->id;

                $fingerprint = TransactionPostingService::computeFingerprint(
                    $user->id,
                    $account->id,
                    $newDate,
                    $newAmount,
                    $locked->transaction_type->value,
                    $newPayee ?? $newDescription,
                );

                $locked->forceFill([
                    'journal_entry_id' => $newJournalId,
                    'financial_account_id' => $account->id,
                    'category_id' => $locked->transaction_type === TransactionType::ADJUSTMENT ? null : $newCategoryId,
                    'transaction_date' => $newDate,
                    'currency_code' => $account->currency_code,
                    'amount' => $newAmount,
                    'base_currency_code' => $baseCurrencyCode,
                    'fx_rate_to_base' => $fx->rate,
                    'base_amount' => $baseEquivalent->amount,
                    'description' => $newDescription,
                    'payee' => $newPayee,
                    'notes' => $newNotes,
                    'reference_number' => $newRef,
                    'is_split' => $newIsSplit,
                    'duplicate_fingerprint' => $fingerprint,
                ])->save();

                // Replace splits cleanly
                TransactionSplit::query()->withoutTenantScope()->where('transaction_id', $locked->id)->delete();
                foreach ($splitRowsToInsert as $sRow) {
                    $split = TransactionSplit::query()->withoutTenantScope()->create([
                        'user_id' => $user->id,
                        'transaction_id' => $locked->id,
                        'category_id' => $sRow['category_id'],
                        'amount' => $sRow['amount'],
                        'base_amount' => $sRow['base_amount'],
                        'memo' => $sRow['memo'],
                        'sort_order' => $sRow['sort_order'],
                    ]);
                    if ($sRow['tag_ids'] !== []) {
                        $split->syncUserTags($user, $sRow['tag_ids']);
                    }
                }
            }

            if (array_key_exists('tag_ids', $data) && is_array($data['tag_ids'])) {
                $locked->syncUserTags($user, array_values(array_map(intval(...), $data['tag_ids'])));
            }

            $nextRev = ((int) TransactionRevision::query()
                ->withoutTenantScope()
                ->where('transaction_id', $locked->id)
                ->max('revision_number')) + 1;

            TransactionRevision::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'transaction_id' => $locked->id,
                'revision_number' => $nextRev,
                'action' => 'updated',
                'previous_journal_entry_id' => $prevJournalId,
                'new_journal_entry_id' => $newJournalId,
                'snapshot_before' => $snapshotBefore,
                'snapshot_after' => $this->snapshot($locked->refresh()),
                'change_reason' => $changeReason,
                'created_at' => now(),
            ]);

            $this->auditLogger->record(
                eventType: 'transaction.updated',
                userId: $user->id,
                auditableType: Transaction::class,
                auditableId: $locked->id,
                oldValues: $snapshotBefore,
                newValues: $this->snapshot($locked),
                metadata: ['monetary_change' => $hasMonetaryChange, 'reason' => $changeReason],
            );

            return $locked->refresh();
        });

        return $updated->load(['financialAccount', 'counterAccount', 'category', 'tags', 'splits.category', 'splits.tags', 'journalEntry.lines']);
    }

    public function void(
        User $user,
        Transaction $transaction,
        string $reason,
        bool $confirmReconciledOverride = false,
    ): Transaction {
        if ($transaction->status === TransactionStatus::VOIDED) {
            throw new FinoraDomainException(
                ErrorCode::TRANSACTION_ALREADY_VOIDED,
                'This transaction has already been voided.',
                409,
            );
        }

        if ($transaction->is_reconciled && ! $confirmReconciledOverride) {
            throw new FinoraDomainException(
                ErrorCode::RECONCILED_TRANSACTION_LOCKED,
                'This transaction is reconciled. Pass confirm_reconciled_override=true to void it.',
                422,
                ['confirm_reconciled_override' => ['Explicit confirmation is required to void a reconciled transaction.']],
            );
        }

        $trimmedReason = trim($reason);

        $voided = DB::transaction(function () use ($user, $transaction, $trimmedReason): Transaction {
            /** @var Transaction $locked */
            $locked = Transaction::query()
                ->withoutTenantScope()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            $snapshotBefore = $this->snapshot($locked);

            /** @var JournalEntry $journal */
            $journal = JournalEntry::query()->withoutTenantScope()->findOrFail($locked->journal_entry_id);
            $reversalEntry = $this->reversalService->reverse($user, $journal, $trimmedReason);

            $locked->forceFill([
                'status' => TransactionStatus::VOIDED,
                'voided_at' => now(),
                'void_reason' => $trimmedReason,
            ])->save();

            $nextRev = ((int) TransactionRevision::query()
                ->withoutTenantScope()
                ->where('transaction_id', $locked->id)
                ->max('revision_number')) + 1;

            TransactionRevision::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'transaction_id' => $locked->id,
                'revision_number' => $nextRev,
                'action' => 'voided',
                'previous_journal_entry_id' => $journal->id,
                'new_journal_entry_id' => $reversalEntry->id,
                'snapshot_before' => $snapshotBefore,
                'snapshot_after' => $this->snapshot($locked->refresh()),
                'change_reason' => $trimmedReason,
                'created_at' => now(),
            ]);

            $this->auditLogger->record(
                eventType: 'transaction.voided',
                userId: $user->id,
                auditableType: Transaction::class,
                auditableId: $locked->id,
                oldValues: $snapshotBefore,
                newValues: ['status' => 'voided', 'void_reason' => $trimmedReason],
            );

            return $locked->refresh();
        });

        return $voided->load(['financialAccount', 'counterAccount', 'category', 'tags', 'splits.category', 'splits.tags']);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Transaction $txn): array
    {
        return [
            'status' => $txn->status->value,
            'transaction_type' => $txn->transaction_type->value,
            'financial_account_id' => $txn->financial_account_id,
            'category_id' => $txn->category_id,
            'transaction_date' => $txn->transaction_date->toDateString(),
            'amount' => $txn->amount,
            'base_amount' => $txn->base_amount,
            'description' => $txn->description,
            'payee' => $txn->payee,
            'notes' => $txn->notes,
            'is_split' => $txn->is_split,
        ];
    }
}
