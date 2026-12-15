<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Services;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Ledger\Services\LedgerPostingService;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Liabilities\Enums\ReceivableInterestConvention;
use App\Domains\Liabilities\Enums\ReceivableStatus;
use App\Domains\Liabilities\Models\DebtReceivable;
use App\Domains\Transactions\DTOs\CustomDomainTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\TransactionPostingService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DebtReceivableService
{
    public function __construct(
        private readonly LedgerPostingService $ledgerPostingService,
        private readonly SystemLedgerProvisioner $systemLedgerProvisioner,
        private readonly TransactionPostingService $transactionPostingService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summaryAndList(User $user, ?string $status = null): array
    {
        $query = DebtReceivable::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderByDesc('lent_date');

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        $items = $query->get();
        $today = Carbon::today();

        $activeCount = 0;
        $overdueCount = 0;
        $totalLent = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $totalOutstanding = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);

        $serialized = [];
        foreach ($items as $r) {
            if (in_array($r->status, [ReceivableStatus::ACTIVE, ReceivableStatus::PARTIAL], true)) {
                $activeCount++;
                $totalLent = $totalLent->plus($r->principal_lent)->toScale(4, RoundingMode::HalfUp);
                $totalOutstanding = $totalOutstanding->plus($r->principal_outstanding)->toScale(4, RoundingMode::HalfUp);
                if ($r->due_date !== null && $r->due_date->lt($today)) {
                    $overdueCount++;
                }
            }
            $serialized[] = $this->serialize($r);
        }

        return [
            'summary' => [
                'active_count' => $activeCount,
                'overdue_count' => $overdueCount,
                'total_lent' => $totalLent->__toString(),
                'total_outstanding' => $totalOutstanding->__toString(),
            ],
            'receivables' => $serialized,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): DebtReceivable
    {
        return DB::transaction(function () use ($user, $data): DebtReceivable {
            $profile = $user->financialProfile;
            $currency = strtoupper((string) ($data['currency_code'] ?? ($profile !== null ? $profile->base_currency_code : 'USD')));
            $principal = BigDecimal::of((string) $data['principal_lent'])->toScale(4, RoundingMode::HalfUp);
            $lentDate = (string) ($data['lent_date'] ?? Carbon::today()->toDateString());
            $counterparty = trim((string) $data['counterparty_name']);

            $receivable = DebtReceivable::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'counterparty_name' => $counterparty,
                'counterparty_contact' => isset($data['counterparty_contact']) ? trim((string) $data['counterparty_contact']) : null,
                'currency_code' => $currency,
                'principal_lent' => $principal->__toString(),
                'principal_outstanding' => $principal->__toString(),
                'interest_rate' => BigDecimal::of((string) ($data['interest_rate'] ?? '0'))->toScale(6, RoundingMode::HalfUp)->__toString(),
                'interest_convention' => ReceivableInterestConvention::from((string) ($data['interest_convention'] ?? ReceivableInterestConvention::NONE->value)),
                'lent_date' => $lentDate,
                'due_date' => isset($data['due_date']) ? (string) $data['due_date'] : null,
                'status' => ReceivableStatus::ACTIVE,
                'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
            ]);

            $receivableLedger = $this->systemLedgerProvisioner->getSystemAccount($user, SystemLedgerKey::MONEY_LENT_RECEIVABLE);
            $isExisting = (bool) ($data['is_existing_receivable'] ?? false);
            $accountId = isset($data['financial_account_id']) ? (int) $data['financial_account_id'] : null;

            if (! $isExisting && $accountId !== null) {
                /** @var FinancialAccount|null $account */
                $account = FinancialAccount::query()->withoutTenantScope()->where('user_id', $user->id)->find($accountId);
                if ($account === null) {
                    throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Disbursement account not found.', 404);
                }

                // Lending money: DR Asset:MoneyLentReceivable / CR Asset:Bank (ZERO Expense, Net Worth unchanged!)
                $this->transactionPostingService->postCustomJournalTransaction($user, new CustomDomainTransactionDto(
                    transactionType: TransactionType::DEBT_RECEIPT,
                    financialAccountId: $account->id,
                    transactionDate: $lentDate,
                    amount: $principal->__toString(),
                    description: 'Money lent to '.$counterparty,
                    journalDraft: new JournalPostingDraft(
                        entryDate: $lentDate,
                        description: 'Money lent to '.$counterparty,
                        sourceType: 'debt_receivables',
                        sourceId: $receivable->id,
                        lines: [
                            new JournalLineDraft(
                                ledgerAccountId: $receivableLedger->id,
                                direction: NormalBalance::DEBIT,
                                nativeAmount: $principal->__toString(),
                                currencyCode: $currency,
                                memo: 'Money lent receivable created',
                            ),
                            new JournalLineDraft(
                                ledgerAccountId: $account->ledger_account_id,
                                direction: NormalBalance::CREDIT,
                                nativeAmount: $principal->__toString(),
                                currencyCode: $account->currency_code,
                                memo: 'Cash lent to '.$counterparty,
                            ),
                        ],
                    ),
                    sourceModule: 'debt_receivables',
                    sourceRecordId: $receivable->id,
                    payee: $counterparty,
                ));
            } else {
                $openingEquity = $this->systemLedgerProvisioner->getSystemAccount($user, SystemLedgerKey::OPENING_BALANCE_EQUITY);
                $this->ledgerPostingService->post($user, new JournalPostingDraft(
                    entryDate: $lentDate,
                    description: 'Existing money lent receivable: '.$counterparty,
                    sourceType: 'debt_receivables',
                    sourceId: $receivable->id,
                    lines: [
                        new JournalLineDraft(
                            ledgerAccountId: $receivableLedger->id,
                            direction: NormalBalance::DEBIT,
                            nativeAmount: $principal->__toString(),
                            currencyCode: $currency,
                            memo: 'Existing money lent receivable',
                        ),
                        new JournalLineDraft(
                            ledgerAccountId: $openingEquity->id,
                            direction: NormalBalance::CREDIT,
                            nativeAmount: $principal->__toString(),
                            currencyCode: $currency,
                            memo: 'Opening equity offset',
                        ),
                    ],
                ));
            }

            $this->auditLogger->record(
                eventType: 'debt_receivable.created',
                userId: $user->id,
                auditableType: DebtReceivable::class,
                auditableId: $receivable->id,
                newValues: ['counterparty_name' => $counterparty, 'principal_lent' => $principal->__toString()],
            );

            return $receivable->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordRepayment(User $user, DebtReceivable $receivable, array $data): DebtReceivable
    {
        return DB::transaction(function () use ($user, $receivable, $data): DebtReceivable {
            /** @var DebtReceivable $locked */
            $locked = DebtReceivable::query()->withoutTenantScope()->lockForUpdate()->findOrFail($receivable->id);

            if (in_array($locked->status, [ReceivableStatus::REPAID, ReceivableStatus::WRITTEN_OFF], true)) {
                throw new FinoraDomainException(
                    ErrorCode::HISTORICAL_OCCURRENCE_IMMUTABLE,
                    'Receivable is already repaid or written off.',
                    409,
                );
            }

            /** @var FinancialAccount|null $account */
            $account = FinancialAccount::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->find((int) $data['financial_account_id']);
            if ($account === null) {
                throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Deposit account not found.', 404);
            }

            $principalReceived = BigDecimal::of((string) $data['principal_received'])->toScale(4, RoundingMode::HalfUp);
            $interestReceived = BigDecimal::of((string) ($data['interest_received'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
            $outstanding = BigDecimal::of($locked->principal_outstanding)->toScale(4, RoundingMode::HalfUp);

            if (! $principalReceived->isPositive() && ! $interestReceived->isPositive()) {
                throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Repayment amount must be positive.', 422);
            }
            if ($principalReceived->isGreaterThan($outstanding)) {
                throw new FinoraDomainException(
                    ErrorCode::VALIDATION_FAILED,
                    'principal_received exceeds remaining principal_outstanding.',
                    422,
                );
            }

            $totalInflow = $principalReceived->plus($interestReceived)->toScale(4, RoundingMode::HalfUp);
            $paymentDate = (string) $data['payment_date'];

            $receivableLedger = $this->systemLedgerProvisioner->getSystemAccount($user, SystemLedgerKey::MONEY_LENT_RECEIVABLE);
            $lines = [
                new JournalLineDraft(
                    ledgerAccountId: $account->ledger_account_id,
                    direction: NormalBalance::DEBIT,
                    nativeAmount: $totalInflow->__toString(),
                    currencyCode: $account->currency_code,
                    memo: 'Repayment received from '.$locked->counterparty_name,
                ),
            ];
            if ($principalReceived->isPositive()) {
                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $receivableLedger->id,
                    direction: NormalBalance::CREDIT,
                    nativeAmount: $principalReceived->__toString(),
                    currencyCode: $locked->currency_code,
                    memo: 'Principal receivable reduced',
                );
            }
            if ($interestReceived->isPositive()) {
                $interestIncomeLedger = $this->ensureAuxiliaryLedger(
                    $user,
                    'SYS-IN-LENT-INT',
                    'Interest Income (Money Lent)',
                    LedgerAccountType::INCOME,
                    NormalBalance::CREDIT,
                    $locked->currency_code,
                );
                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $interestIncomeLedger->id,
                    direction: NormalBalance::CREDIT,
                    nativeAmount: $interestReceived->__toString(),
                    currencyCode: $locked->currency_code,
                    memo: 'Interest earned on money lent',
                );
            }

            $this->transactionPostingService->postCustomJournalTransaction($user, new CustomDomainTransactionDto(
                transactionType: TransactionType::DEBT_REPAYMENT,
                financialAccountId: $account->id,
                transactionDate: $paymentDate,
                amount: $totalInflow->__toString(),
                description: 'Money lent repayment from '.$locked->counterparty_name,
                journalDraft: new JournalPostingDraft(
                    entryDate: $paymentDate,
                    description: 'Money lent repayment from '.$locked->counterparty_name,
                    sourceType: 'debt_receivables',
                    sourceId: $locked->id,
                    lines: $lines,
                ),
                sourceModule: 'debt_receivables',
                sourceRecordId: $locked->id,
                payee: $locked->counterparty_name,
            ));

            $newOutstanding = $outstanding->minus($principalReceived)->toScale(4, RoundingMode::HalfUp);
            $locked->update([
                'principal_outstanding' => $newOutstanding->__toString(),
                'status' => $newOutstanding->isZero() ? ReceivableStatus::REPAID : ReceivableStatus::PARTIAL,
            ]);

            $this->auditLogger->record(
                eventType: 'debt_receivable.repayment_recorded',
                userId: $user->id,
                auditableType: DebtReceivable::class,
                auditableId: $locked->id,
                newValues: [
                    'principal_received' => $principalReceived->__toString(),
                    'interest_received' => $interestReceived->__toString(),
                    'principal_outstanding' => $newOutstanding->__toString(),
                ],
            );

            return $locked->refresh();
        });
    }

    public function writeOff(User $user, DebtReceivable $receivable, string $writeOffDate, ?string $reason = null): DebtReceivable
    {
        return DB::transaction(function () use ($user, $receivable, $writeOffDate, $reason): DebtReceivable {
            /** @var DebtReceivable $locked */
            $locked = DebtReceivable::query()->withoutTenantScope()->lockForUpdate()->findOrFail($receivable->id);

            if (in_array($locked->status, [ReceivableStatus::REPAID, ReceivableStatus::WRITTEN_OFF], true)) {
                throw new FinoraDomainException(
                    ErrorCode::HISTORICAL_OCCURRENCE_IMMUTABLE,
                    'Receivable is already repaid or written off.',
                    409,
                );
            }

            $outstanding = BigDecimal::of($locked->principal_outstanding)->toScale(4, RoundingMode::HalfUp);
            if ($outstanding->isPositive()) {
                $receivableLedger = $this->systemLedgerProvisioner->getSystemAccount($user, SystemLedgerKey::MONEY_LENT_RECEIVABLE);
                $badDebtLedger = $this->ensureAuxiliaryLedger(
                    $user,
                    'SYS-EX-BADDEBT',
                    'Bad Debt Write-Off Expense',
                    LedgerAccountType::EXPENSE,
                    NormalBalance::DEBIT,
                    $locked->currency_code,
                );

                $this->ledgerPostingService->post($user, new JournalPostingDraft(
                    entryDate: $writeOffDate,
                    description: 'Bad debt write-off: '.$locked->counterparty_name,
                    sourceType: 'debt_receivables',
                    sourceId: $locked->id,
                    lines: [
                        new JournalLineDraft(
                            ledgerAccountId: $badDebtLedger->id,
                            direction: NormalBalance::DEBIT,
                            nativeAmount: $outstanding->__toString(),
                            currencyCode: $locked->currency_code,
                            memo: $reason ?? 'Uncollectible receivable write-off',
                        ),
                        new JournalLineDraft(
                            ledgerAccountId: $receivableLedger->id,
                            direction: NormalBalance::CREDIT,
                            nativeAmount: $outstanding->__toString(),
                            currencyCode: $locked->currency_code,
                            memo: 'Receivable written off',
                        ),
                    ],
                ));
            }

            $locked->update([
                'principal_outstanding' => '0.0000',
                'status' => ReceivableStatus::WRITTEN_OFF,
            ]);

            $this->auditLogger->record(
                eventType: 'debt_receivable.written_off',
                userId: $user->id,
                auditableType: DebtReceivable::class,
                auditableId: $locked->id,
                newValues: ['written_off_amount' => $outstanding->__toString(), 'reason' => $reason],
            );

            return $locked->refresh();
        });
    }

    /** @return array<string, mixed> */
    public function serialize(DebtReceivable $r): array
    {
        return [
            'id' => $r->id,
            'counterparty_name' => $r->counterparty_name,
            'counterparty_contact' => $r->counterparty_contact,
            'currency_code' => $r->currency_code,
            'principal_lent' => $r->principal_lent,
            'principal_outstanding' => $r->principal_outstanding,
            'interest_rate' => $r->interest_rate,
            'interest_convention' => $r->interest_convention->value,
            'lent_date' => $r->lent_date->toDateString(),
            'due_date' => $r->due_date?->toDateString(),
            'status' => $r->status->value,
            'notes' => $r->notes,
        ];
    }

    private function ensureAuxiliaryLedger(
        User $user,
        string $code,
        string $name,
        LedgerAccountType $type,
        NormalBalance $normalBalance,
        string $currencyCode,
    ): LedgerAccount {
        /** @var LedgerAccount|null $existing */
        $existing = LedgerAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('code', $code)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return LedgerAccount::query()->withoutTenantScope()->create([
            'user_id' => $user->id,
            'code' => $code,
            'name' => $name,
            'account_type' => $type,
            'normal_balance' => $normalBalance,
            'currency_code' => $currencyCode,
            'system_key' => null,
            'is_system' => true,
            'is_active' => true,
        ]);
    }
}
