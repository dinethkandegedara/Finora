<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Services;

use App\Domains\Accounts\Enums\ReconciliationStatus;
use App\Domains\Accounts\Models\AccountReconciliation;
use App\Domains\Accounts\Models\AccountReconciliationItem;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Models\JournalLine;
use App\Domains\Ledger\Services\ExchangeRateResolverService;
use App\Domains\Ledger\Services\LedgerPostingService;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Reference\Models\Currency;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Money\MoneyMathService;
use App\Shared\Money\MoneyValue;
use App\Shared\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class AccountReconciliationService
{
    public function __construct(
        private readonly LedgerPostingService $postingService,
        private readonly SystemLedgerProvisioner $ledgerProvisioner,
        private readonly ExchangeRateResolverService $fxResolver,
        private readonly MoneyMathService $moneyMath,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function start(
        User $user,
        FinancialAccount $account,
        string $statementDate,
        string $statementBalance,
        ?string $notes = null,
    ): AccountReconciliation {
        if ($account->is_archived) {
            throw new FinoraDomainException(
                ErrorCode::ACCOUNT_ARCHIVED,
                'Cannot reconcile an archived account.',
                422,
                ['financial_account_id' => ['Archived accounts cannot be reconciled.']],
            );
        }

        $normalizedStatement = MoneyMathService::normalizeDecimal($statementBalance, 4);

        return DB::transaction(function () use ($user, $account, $statementDate, $normalizedStatement, $notes): AccountReconciliation {
            $existingInProgress = AccountReconciliation::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('financial_account_id', $account->id)
                ->where('status', ReconciliationStatus::IN_PROGRESS->value)
                ->lockForUpdate()
                ->exists();

            if ($existingInProgress) {
                throw new FinoraDomainException(
                    ErrorCode::VALIDATION_FAILED,
                    'An in-progress reconciliation already exists for this account.',
                    409,
                    ['reconciliation' => ['Complete or cancel the existing in-progress reconciliation first.']],
                );
            }

            /** @var AccountReconciliation|null $lastCompleted */
            $lastCompleted = AccountReconciliation::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('financial_account_id', $account->id)
                ->where('status', ReconciliationStatus::COMPLETED->value)
                ->orderByDesc('completed_at')
                ->orderByDesc('id')
                ->first();

            $startingCleared = $lastCompleted !== null
                ? MoneyMathService::normalizeDecimal($lastCompleted->statement_balance, 4)
                : '0.0000';

            $discrepancy = (string) BigDecimal::of($normalizedStatement)
                ->minus(BigDecimal::of($startingCleared))
                ->toScale(4, RoundingMode::HalfUp);

            $reconciliation = AccountReconciliation::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'financial_account_id' => $account->id,
                'statement_date' => $statementDate,
                'statement_balance' => $normalizedStatement,
                'starting_cleared_balance' => $startingCleared,
                'cleared_balance' => $startingCleared,
                'discrepancy' => $discrepancy,
                'status' => ReconciliationStatus::IN_PROGRESS,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            return $reconciliation->refresh();
        });
    }

    /**
     * @param  list<int>  $clearLineIds
     * @param  list<int>  $unclearLineIds
     */
    public function toggleClearedItems(
        User $user,
        AccountReconciliation $reconciliation,
        array $clearLineIds,
        array $unclearLineIds,
    ): AccountReconciliation {
        if ($reconciliation->status !== ReconciliationStatus::IN_PROGRESS) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Only in-progress reconciliations can be modified.',
                422,
            );
        }

        return DB::transaction(function () use ($user, $reconciliation, $clearLineIds, $unclearLineIds): AccountReconciliation {
            /** @var AccountReconciliation $lockedRec */
            $lockedRec = AccountReconciliation::query()
                ->withoutTenantScope()
                ->where('id', $reconciliation->id)
                ->lockForUpdate()
                ->firstOrFail();

            $account = $lockedRec->financialAccount()->withoutTenantScope()->firstOrFail();
            $allIds = array_values(array_unique(array_merge($clearLineIds, $unclearLineIds)));

            if ($allIds !== []) {
                $validLines = JournalLine::query()
                    ->withoutTenantScope()
                    ->where('user_id', $user->id)
                    ->where('ledger_account_id', $account->ledger_account_id)
                    ->whereIn('id', $allIds)
                    ->pluck('id')
                    ->all();

                if (count($validLines) !== count($allIds)) {
                    throw new FinoraDomainException(
                        ErrorCode::VALIDATION_FAILED,
                        'One or more journal lines do not belong to this financial account.',
                        422,
                        ['journal_line_ids' => ['Invalid journal line selection.']],
                    );
                }

                $alreadyCompleted = AccountReconciliationItem::query()
                    ->withoutTenantScope()
                    ->where('user_id', $user->id)
                    ->whereIn('journal_line_id', $allIds)
                    ->where('is_cleared', true)
                    ->whereHas('reconciliation', function ($query) use ($lockedRec): void {
                        $query->withoutTenantScope()
                            ->where('id', '!=', $lockedRec->id)
                            ->where('status', ReconciliationStatus::COMPLETED->value);
                    })
                    ->exists();

                if ($alreadyCompleted) {
                    throw new FinoraDomainException(
                        ErrorCode::RECONCILED_TRANSACTION_LOCKED,
                        'One or more selected lines were already cleared in a completed reconciliation.',
                        422,
                    );
                }
            }

            $now = now();
            foreach ($clearLineIds as $lineId) {
                AccountReconciliationItem::query()->withoutTenantScope()->updateOrCreate(
                    [
                        'reconciliation_id' => $lockedRec->id,
                        'journal_line_id' => $lineId,
                    ],
                    [
                        'user_id' => $user->id,
                        'is_cleared' => true,
                        'cleared_at' => $now,
                    ],
                );
            }

            if ($unclearLineIds !== []) {
                AccountReconciliationItem::query()
                    ->withoutTenantScope()
                    ->where('reconciliation_id', $lockedRec->id)
                    ->whereIn('journal_line_id', $unclearLineIds)
                    ->delete();
            }

            return $this->recalculateAndPersist($account, $lockedRec);
        });
    }

    public function finalize(
        User $user,
        AccountReconciliation $reconciliation,
        bool $postAdjustmentIfNeeded = false,
    ): AccountReconciliation {
        if ($reconciliation->status !== ReconciliationStatus::IN_PROGRESS) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Only in-progress reconciliations can be finalized.',
                422,
            );
        }

        return DB::transaction(function () use ($user, $reconciliation, $postAdjustmentIfNeeded): AccountReconciliation {
            /** @var AccountReconciliation $lockedRec */
            $lockedRec = AccountReconciliation::query()
                ->withoutTenantScope()
                ->where('id', $reconciliation->id)
                ->lockForUpdate()
                ->firstOrFail();

            $account = $lockedRec->financialAccount()->withoutTenantScope()->with('ledgerAccount')->firstOrFail();
            $lockedRec = $this->recalculateAndPersist($account, $lockedRec);

            $discrepancyDec = BigDecimal::of($lockedRec->discrepancy);
            $adjustmentEntryId = null;

            if (! $discrepancyDec->isZero()) {
                if (! $postAdjustmentIfNeeded) {
                    throw new FinoraDomainException(
                        ErrorCode::RECONCILIATION_DISCREPANCY_UNRESOLVED,
                        sprintf('Reconciliation has an unresolved discrepancy of %s %s.', $lockedRec->discrepancy, $account->currency_code),
                        422,
                        ['discrepancy' => [$lockedRec->discrepancy]],
                    );
                }

                $entry = $this->postAdjustmentEntry($user, $account, $lockedRec, $discrepancyDec);
                $adjustmentEntryId = $entry->id;

                /** @var JournalLine|null $accountLine */
                $accountLine = $entry->lines->first(
                    fn (JournalLine $line): bool => $line->ledger_account_id === $account->ledger_account_id,
                );

                if ($accountLine !== null) {
                    AccountReconciliationItem::query()->withoutTenantScope()->create([
                        'user_id' => $user->id,
                        'reconciliation_id' => $lockedRec->id,
                        'journal_line_id' => $accountLine->id,
                        'is_cleared' => true,
                        'cleared_at' => now(),
                    ]);
                }

                $lockedRec = $this->recalculateAndPersist($account, $lockedRec);
            }

            $lockedRec->forceFill([
                'status' => ReconciliationStatus::COMPLETED,
                'adjustment_journal_entry_id' => $adjustmentEntryId,
                'completed_at' => now(),
            ])->save();

            $this->auditLogger->record(
                eventType: 'account.reconciliation.completed',
                userId: $user->id,
                auditableType: AccountReconciliation::class,
                auditableId: $lockedRec->id,
                newValues: [
                    'financial_account_id' => $account->id,
                    'statement_date' => $lockedRec->statement_date->toDateString(),
                    'statement_balance' => $lockedRec->statement_balance,
                    'adjustment_journal_entry_id' => $adjustmentEntryId,
                ],
            );

            return $lockedRec->refresh();
        });
    }

    public function cancel(User $user, AccountReconciliation $reconciliation): AccountReconciliation
    {
        if ($reconciliation->status !== ReconciliationStatus::IN_PROGRESS) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Only in-progress reconciliations can be cancelled.',
                422,
            );
        }

        return DB::transaction(function () use ($user, $reconciliation): AccountReconciliation {
            /** @var AccountReconciliation $lockedRec */
            $lockedRec = AccountReconciliation::query()
                ->withoutTenantScope()
                ->where('id', $reconciliation->id)
                ->lockForUpdate()
                ->firstOrFail();

            AccountReconciliationItem::query()
                ->withoutTenantScope()
                ->where('reconciliation_id', $lockedRec->id)
                ->delete();

            $lockedRec->forceFill([
                'status' => ReconciliationStatus::CANCELLED,
            ])->save();

            $this->auditLogger->record(
                eventType: 'account.reconciliation.cancelled',
                userId: $user->id,
                auditableType: AccountReconciliation::class,
                auditableId: $lockedRec->id,
                newValues: ['financial_account_id' => $lockedRec->financial_account_id],
            );

            return $lockedRec->refresh();
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getWorkbenchLines(User $user, FinancialAccount $account, AccountReconciliation $reconciliation): array
    {
        $completedLineIds = AccountReconciliationItem::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('is_cleared', true)
            ->whereHas('reconciliation', function ($query) use ($reconciliation): void {
                $query->withoutTenantScope()
                    ->where('id', '!=', $reconciliation->id)
                    ->where('status', ReconciliationStatus::COMPLETED->value);
            })
            ->pluck('journal_line_id')
            ->all();

        $clearedInCurrent = AccountReconciliationItem::query()
            ->withoutTenantScope()
            ->where('reconciliation_id', $reconciliation->id)
            ->where('is_cleared', true)
            ->pluck('journal_line_id')
            ->all();
        $clearedLookup = array_flip($clearedInCurrent);

        $statementDate = $reconciliation->statement_date->toDateString();

        $lines = JournalLine::query()
            ->withoutTenantScope()
            ->with('journalEntry')
            ->where('user_id', $user->id)
            ->where('ledger_account_id', $account->ledger_account_id)
            ->whereHas('journalEntry', function ($query) use ($statementDate): void {
                $query->withoutTenantScope()->whereDate('entry_date', '<=', $statementDate);
            })
            ->when($completedLineIds !== [], fn ($q) => $q->whereNotIn('id', $completedLineIds))
            ->orderBy('id')
            ->get();

        $isCreditNormal = $account->account_type->ledgerAccountType()->normalBalance() === NormalBalance::CREDIT;

        $result = [];
        foreach ($lines as $line) {
            $debit = BigDecimal::of($line->debit_native_amount);
            $credit = BigDecimal::of($line->credit_native_amount);
            $signedDelta = $isCreditNormal
                ? (string) $credit->minus($debit)->toScale(4, RoundingMode::HalfUp)
                : (string) $debit->minus($credit)->toScale(4, RoundingMode::HalfUp);

            $result[] = [
                'journal_line_id' => $line->id,
                'journal_entry_id' => $line->journal_entry_id,
                'entry_number' => $line->journalEntry->entry_number,
                'entry_date' => substr((string) $line->journalEntry->entry_date, 0, 10),
                'description' => $line->journalEntry->description,
                'memo' => $line->memo,
                'debit_native_amount' => $line->debit_native_amount,
                'credit_native_amount' => $line->credit_native_amount,
                'signed_delta' => $signedDelta,
                'is_cleared' => isset($clearedLookup[$line->id]),
            ];
        }

        return $result;
    }

    private function recalculateAndPersist(FinancialAccount $account, AccountReconciliation $reconciliation): AccountReconciliation
    {
        $isCreditNormal = $account->account_type->ledgerAccountType()->normalBalance() === NormalBalance::CREDIT;

        $clearedLines = JournalLine::query()
            ->withoutTenantScope()
            ->whereIn('id', function ($sub) use ($reconciliation): void {
                $sub->select('journal_line_id')
                    ->from('account_reconciliation_items')
                    ->where('reconciliation_id', $reconciliation->id)
                    ->where('is_cleared', true);
            })
            ->get(['debit_native_amount', 'credit_native_amount']);

        $cleared = BigDecimal::of($reconciliation->starting_cleared_balance);
        foreach ($clearedLines as $line) {
            $debit = BigDecimal::of($line->debit_native_amount);
            $credit = BigDecimal::of($line->credit_native_amount);
            $delta = $isCreditNormal ? $credit->minus($debit) : $debit->minus($credit);
            $cleared = $cleared->plus($delta);
        }

        $clearedStr = (string) $cleared->toScale(4, RoundingMode::HalfUp);
        $discrepancyStr = (string) BigDecimal::of($reconciliation->statement_balance)
            ->minus(BigDecimal::of($clearedStr))
            ->toScale(4, RoundingMode::HalfUp);

        $reconciliation->forceFill([
            'cleared_balance' => $clearedStr,
            'discrepancy' => $discrepancyStr,
        ])->save();

        return $reconciliation->refresh();
    }

    private function postAdjustmentEntry(
        User $user,
        FinancialAccount $account,
        AccountReconciliation $reconciliation,
        BigDecimal $discrepancyDec,
    ): JournalEntry {
        $equityAccount = $this->ledgerProvisioner->getSystemAccount($user, SystemLedgerKey::RECONCILIATION_ADJUSTMENT_EQUITY);

        $baseCurrencyRaw = $user->financialProfile()->value('base_currency_code');
        $baseCurrencyCode = is_string($baseCurrencyRaw) && strlen($baseCurrencyRaw) === 3 ? $baseCurrencyRaw : 'USD';

        $nativeScale = (int) (Currency::query()->where('code', $account->currency_code)->value('decimal_digits') ?? 2);
        $baseScale = (int) (Currency::query()->where('code', $baseCurrencyCode)->value('decimal_digits') ?? 2);

        $absNative = (string) $discrepancyDec->abs()->toScale(4, RoundingMode::HalfUp);
        $statementDate = $reconciliation->statement_date->toDateString();

        $fx = $this->fxResolver->resolve($user->id, $account->currency_code, $baseCurrencyCode, $statementDate);
        $baseEquivalent = $this->moneyMath->convert(
            new MoneyValue($absNative, $account->currency_code, $nativeScale),
            $baseCurrencyCode,
            $baseScale,
            $fx->rate,
        );

        $isAsset = $account->account_type->ledgerAccountType() === LedgerAccountType::ASSET;
        $isPositive = $discrepancyDec->isPositive();

        // Asset positive discrepancy (need to increase asset) -> DR Account / CR Equity
        // Liability positive discrepancy (need to increase CC debt) -> DR Equity / CR Account
        $debitAccount = ($isAsset && $isPositive) || (! $isAsset && ! $isPositive);

        $accountLine = new JournalLineDraft(
            ledgerAccountId: $account->ledger_account_id,
            direction: $debitAccount ? NormalBalance::DEBIT : NormalBalance::CREDIT,
            nativeAmount: $absNative,
            currencyCode: $account->currency_code,
            fxRateOverride: $fx->rate,
            memo: 'Statement reconciliation adjustment',
            baseAmountOverride: $baseEquivalent->amount,
        );

        $equityLine = new JournalLineDraft(
            ledgerAccountId: $equityAccount->id,
            direction: $debitAccount ? NormalBalance::CREDIT : NormalBalance::DEBIT,
            nativeAmount: $baseEquivalent->amount,
            currencyCode: $baseCurrencyCode,
            fxRateOverride: '1.0000000000',
            memo: sprintf('Reconciliation adjustment offset (%s)', $account->name),
            baseAmountOverride: $baseEquivalent->amount,
        );

        return $this->postingService->post(
            $user,
            new JournalPostingDraft(
                entryDate: $statementDate,
                description: sprintf('Reconciliation adjustment for %s (%s)', $account->name, $statementDate),
                sourceType: 'account_reconciliation_adjustment',
                sourceId: $reconciliation->id,
                lines: [$accountLine, $equityLine],
            ),
        )->load('lines');
    }
}
