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
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use App\Domains\Liabilities\Enums\CompoundingFrequency;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Enums\InterestConvention;
use App\Domains\Liabilities\Enums\LiabilityStatus;
use App\Domains\Liabilities\Enums\LiabilityType;
use App\Domains\Liabilities\Enums\PaymentFrequency;
use App\Domains\Liabilities\Enums\PaymentType;
use App\Domains\Liabilities\Enums\PrepaymentMode;
use App\Domains\Liabilities\Enums\RatePeriod;
use App\Domains\Liabilities\Enums\ScheduleStatus;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Liabilities\Models\LiabilityPayment;
use App\Domains\Liabilities\Models\LiabilitySchedule;
use App\Domains\Transactions\DTOs\CustomDomainTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\TransactionMutationService;
use App\Domains\Transactions\Services\TransactionPostingService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LiabilityManagementService
{
    public function __construct(
        private readonly AmortizationScheduleService $scheduleService,
        private readonly CustomRuleConfigValidator $ruleValidator,
        private readonly LedgerPostingService $ledgerPostingService,
        private readonly SystemLedgerProvisioner $systemLedgerProvisioner,
        private readonly TransactionPostingService $transactionPostingService,
        private readonly TransactionMutationService $transactionMutationService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Liability
    {
        /** @var array<string, mixed>|null $customConfig */
        $customConfig = isset($data['custom_rule_config']) && is_array($data['custom_rule_config'])
            ? $this->ruleValidator->validate($data['custom_rule_config'])
            : null;

        return DB::transaction(function () use ($user, $data, $customConfig): Liability {
            $profile = $user->financialProfile;
            $currency = strtoupper((string) ($data['currency_code'] ?? ($profile !== null ? $profile->base_currency_code : 'USD')));
            $principal = BigDecimal::of((string) $data['principal_original'])->toScale(4, RoundingMode::HalfUp);
            $startDate = (string) ($data['start_date'] ?? Carbon::today()->toDateString());
            $name = trim((string) $data['name']);

            $ledgerAccount = LedgerAccount::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'code' => 'LIAB-'.strtoupper(Str::random(8)),
                'name' => 'Liability: '.$name,
                'account_type' => LedgerAccountType::LIABILITY,
                'normal_balance' => NormalBalance::CREDIT,
                'currency_code' => $currency,
                'system_key' => null,
                'is_system' => false,
                'is_active' => true,
            ]);

            $liability = Liability::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'ledger_account_id' => $ledgerAccount->id,
                'name' => $name,
                'liability_type' => LiabilityType::from((string) $data['liability_type']),
                'lender_name' => isset($data['lender_name']) ? trim((string) $data['lender_name']) : null,
                'account_reference' => isset($data['account_reference']) ? trim((string) $data['account_reference']) : null,
                'currency_code' => $currency,
                'principal_original' => $principal->__toString(),
                'principal_outstanding' => $principal->__toString(),
                'accrued_interest_unpaid' => '0.0000',
                'unpaid_fees' => '0.0000',
                'interest_convention' => InterestConvention::from((string) $data['interest_convention']),
                'day_count_basis' => DayCountBasis::from((string) ($data['day_count_basis'] ?? DayCountBasis::ACT_365->value)),
                'compounding_frequency' => CompoundingFrequency::from((string) ($data['compounding_frequency'] ?? CompoundingFrequency::MONTHLY->value)),
                'interest_rate' => BigDecimal::of((string) ($data['interest_rate'] ?? '0'))->toScale(6, RoundingMode::HalfUp)->__toString(),
                'rate_period' => RatePeriod::from((string) ($data['rate_period'] ?? RatePeriod::ANNUAL->value)),
                'payment_frequency' => PaymentFrequency::from((string) ($data['payment_frequency'] ?? PaymentFrequency::MONTHLY->value)),
                'term_periods' => isset($data['term_periods']) ? (int) $data['term_periods'] : null,
                'start_date' => $startDate,
                'first_payment_date' => isset($data['first_payment_date']) ? (string) $data['first_payment_date'] : null,
                'maturity_date' => isset($data['maturity_date']) ? (string) $data['maturity_date'] : null,
                'last_accrual_date' => $startDate,
                'prepayment_mode' => PrepaymentMode::from((string) ($data['prepayment_mode'] ?? PrepaymentMode::REDUCE_TERM->value)),
                'payment_waterfall_json' => isset($data['payment_waterfall_json']) && is_array($data['payment_waterfall_json']) ? $data['payment_waterfall_json'] : null,
                'custom_rule_config' => $customConfig,
                'status' => LiabilityStatus::ACTIVE,
                'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
            ]);

            // Generate amortization schedule if term_periods is configured
            if ($liability->term_periods !== null && $liability->term_periods >= 1) {
                $schedule = $this->scheduleService->buildSchedule(
                    LiabilityTermsDto::fromModel($liability),
                    $startDate,
                    $liability->first_payment_date?->toDateString(),
                );
                $this->scheduleService->persistSchedule($liability, $schedule);

                if ($liability->maturity_date === null && $schedule->installments !== []) {
                    $lastDue = $schedule->installments[count($schedule->installments) - 1]['due_date'];
                    $liability->update(['maturity_date' => $lastDue]);
                }
            }

            $isExisting = (bool) ($data['is_existing_liability'] ?? true);
            $disbursementAccountId = isset($data['disbursement_account_id']) ? (int) $data['disbursement_account_id'] : null;

            if (! $isExisting && $disbursementAccountId !== null) {
                /** @var FinancialAccount|null $bankAccount */
                $bankAccount = FinancialAccount::query()
                    ->withoutTenantScope()
                    ->where('user_id', $user->id)
                    ->find($disbursementAccountId);
                if ($bankAccount === null) {
                    throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Disbursement account not found.', 404);
                }

                $draft = new JournalPostingDraft(
                    entryDate: $startDate,
                    description: 'Loan disbursement: '.$name,
                    sourceType: 'liabilities',
                    sourceId: $liability->id,
                    lines: [
                        new JournalLineDraft(
                            ledgerAccountId: $bankAccount->ledger_account_id,
                            direction: NormalBalance::DEBIT,
                            nativeAmount: $principal->__toString(),
                            currencyCode: $bankAccount->currency_code,
                            memo: 'Loan cash disbursement',
                        ),
                        new JournalLineDraft(
                            ledgerAccountId: $ledgerAccount->id,
                            direction: NormalBalance::CREDIT,
                            nativeAmount: $principal->__toString(),
                            currencyCode: $currency,
                            memo: 'Initial loan principal liability',
                        ),
                    ],
                );

                $this->transactionPostingService->postCustomJournalTransaction($user, new CustomDomainTransactionDto(
                    transactionType: TransactionType::DEBT_RECEIPT,
                    financialAccountId: $bankAccount->id,
                    transactionDate: $startDate,
                    amount: $principal->__toString(),
                    description: 'Loan disbursement: '.$name,
                    journalDraft: $draft,
                    sourceModule: 'liabilities',
                    sourceRecordId: $liability->id,
                    payee: $liability->lender_name,
                ));
            } else {
                // Existing pre-Finora liability: DR OpeningBalanceEquity / CR Liability (does NOT inflate bank cash!)
                $openingEquity = $this->systemLedgerProvisioner->getSystemAccount($user, SystemLedgerKey::OPENING_BALANCE_EQUITY);
                $this->ledgerPostingService->post($user, new JournalPostingDraft(
                    entryDate: $startDate,
                    description: 'Opening balance for existing liability: '.$name,
                    sourceType: 'liabilities',
                    sourceId: $liability->id,
                    lines: [
                        new JournalLineDraft(
                            ledgerAccountId: $openingEquity->id,
                            direction: NormalBalance::DEBIT,
                            nativeAmount: $principal->__toString(),
                            currencyCode: $currency,
                            memo: 'Opening balance equity offset',
                        ),
                        new JournalLineDraft(
                            ledgerAccountId: $ledgerAccount->id,
                            direction: NormalBalance::CREDIT,
                            nativeAmount: $principal->__toString(),
                            currencyCode: $currency,
                            memo: 'Existing liability opening principal',
                        ),
                    ],
                ));
            }

            $this->auditLogger->record(
                eventType: 'liability.created',
                userId: $user->id,
                auditableType: Liability::class,
                auditableId: $liability->id,
                newValues: [
                    'name' => $liability->name,
                    'liability_type' => $liability->liability_type->value,
                    'principal_original' => $liability->principal_original,
                    'is_existing_liability' => $isExisting,
                ],
            );

            return $liability->refresh()->load(['schedules', 'payments']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordRepayment(User $user, Liability $liability, array $data): LiabilityPayment
    {
        return DB::transaction(function () use ($user, $liability, $data): LiabilityPayment {
            /** @var Liability $locked */
            $locked = Liability::query()->withoutTenantScope()->lockForUpdate()->findOrFail($liability->id);

            if (in_array($locked->status, [LiabilityStatus::PAID_OFF, LiabilityStatus::SETTLED_EARLY, LiabilityStatus::CLOSED], true)) {
                throw new FinoraDomainException(
                    ErrorCode::HISTORICAL_OCCURRENCE_IMMUTABLE,
                    'Cannot record repayment on a closed or paid-off liability.',
                    409,
                );
            }

            /** @var FinancialAccount|null $account */
            $account = FinancialAccount::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->find((int) $data['financial_account_id']);
            if ($account === null) {
                throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Payment financial account not found.', 404);
            }

            $paymentDate = (string) $data['payment_date'];
            $paymentType = PaymentType::from((string) ($data['payment_type'] ?? PaymentType::REGULAR->value));
            $totalPaid = BigDecimal::of((string) $data['total_paid'])->toScale(4, RoundingMode::HalfUp);
            if (! $totalPaid->isPositive()) {
                throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Repayment amount must be positive.', 422);
            }

            /** @var LiabilitySchedule|null $scheduleRow */
            $scheduleRow = null;
            if (isset($data['liability_schedule_id'])) {
                $scheduleRow = LiabilitySchedule::query()
                    ->withoutTenantScope()
                    ->where('liability_id', $locked->id)
                    ->find((int) $data['liability_schedule_id']);
            } elseif (in_array($paymentType, [PaymentType::REGULAR, PaymentType::PARTIAL], true)) {
                $scheduleRow = LiabilitySchedule::query()
                    ->withoutTenantScope()
                    ->where('liability_id', $locked->id)
                    ->whereIn('status', [ScheduleStatus::OVERDUE->value, ScheduleStatus::DUE->value, ScheduleStatus::PARTIAL->value, ScheduleStatus::UPCOMING->value])
                    ->orderBy('installment_number')
                    ->first();
            }

            $principalOutstanding = BigDecimal::of($locked->principal_outstanding)->toScale(4, RoundingMode::HalfUp);
            $unpaidFees = BigDecimal::of($locked->unpaid_fees)->toScale(4, RoundingMode::HalfUp);
            $accruedUnpaid = BigDecimal::of($locked->accrued_interest_unpaid)->toScale(4, RoundingMode::HalfUp);

            $hasExplicitSplit = array_key_exists('principal_component', $data)
                || array_key_exists('interest_component', $data)
                || array_key_exists('fee_component', $data);

            $dueInterestBaseline = $accruedUnpaid;

            if ($hasExplicitSplit) {
                $principalComp = BigDecimal::of((string) ($data['principal_component'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
                $interestComp = BigDecimal::of((string) ($data['interest_component'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
                $feeComp = BigDecimal::of((string) ($data['fee_component'] ?? '0'))->toScale(4, RoundingMode::HalfUp);

                if ($principalComp->isNegative() || $interestComp->isNegative() || $feeComp->isNegative()) {
                    throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Repayment components cannot be negative.', 422);
                }
                if (! $principalComp->plus($interestComp)->plus($feeComp)->isEqualTo($totalPaid)) {
                    throw new FinoraDomainException(
                        ErrorCode::VALIDATION_FAILED,
                        'principal_component + interest_component + fee_component must equal total_paid.',
                        422,
                    );
                }
            } else {
                // Deterministic Waterfall: Late Fees -> Accrued/Scheduled Interest -> Principal
                $rem = $totalPaid;

                if ($paymentType === PaymentType::ADVANCE_PRINCIPAL) {
                    $feeComp = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
                    $interestComp = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
                    $principalComp = $rem;
                } elseif ($paymentType === PaymentType::INTEREST_ONLY) {
                    $feeComp = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
                    $interestComp = $rem;
                    $principalComp = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
                } else {
                    $dueFees = $unpaidFees;
                    if ($scheduleRow !== null && $dueFees->isZero()) {
                        $dueFees = BigDecimal::of($scheduleRow->scheduled_fees)->toScale(4, RoundingMode::HalfUp);
                    }
                    $dueInterestBaseline = $accruedUnpaid->isPositive()
                        ? $accruedUnpaid
                        : ($scheduleRow !== null ? BigDecimal::of($scheduleRow->scheduled_interest)->toScale(4, RoundingMode::HalfUp) : BigDecimal::zero()->toScale(4, RoundingMode::HalfUp));

                    $feeComp = $rem->isGreaterThanOrEqualTo($dueFees) ? $dueFees : $rem;
                    $rem = $rem->minus($feeComp)->toScale(4, RoundingMode::HalfUp);

                    $interestComp = $rem->isGreaterThanOrEqualTo($dueInterestBaseline) ? $dueInterestBaseline : $rem;
                    $rem = $rem->minus($interestComp)->toScale(4, RoundingMode::HalfUp);

                    $principalComp = $rem;
                }
            }

            if ($principalComp->isGreaterThan($principalOutstanding)) {
                throw new FinoraDomainException(
                    ErrorCode::VALIDATION_FAILED,
                    'Principal component exceeds remaining principal outstanding.',
                    422,
                );
            }

            // Build balanced 4-leg journal: DR Liability (P) + DR LoanInterest (I) + DR LateFee (F) / CR Bank (P+I+F)
            $lines = [];
            if ($principalComp->isPositive()) {
                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $locked->ledger_account_id,
                    direction: NormalBalance::DEBIT,
                    nativeAmount: $principalComp->__toString(),
                    currencyCode: $locked->currency_code,
                    memo: 'Principal repayment',
                );
            }
            if ($interestComp->isPositive()) {
                $interestAcct = $this->systemLedgerProvisioner->getSystemAccount($user, SystemLedgerKey::LOAN_INTEREST_EXPENSE);
                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $interestAcct->id,
                    direction: NormalBalance::DEBIT,
                    nativeAmount: $interestComp->__toString(),
                    currencyCode: $locked->currency_code,
                    memo: 'Loan interest expense',
                );
            }
            if ($feeComp->isPositive()) {
                $feeAcct = $this->systemLedgerProvisioner->getSystemAccount($user, SystemLedgerKey::LATE_FEE_PENALTY_EXPENSE);
                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $feeAcct->id,
                    direction: NormalBalance::DEBIT,
                    nativeAmount: $feeComp->__toString(),
                    currencyCode: $locked->currency_code,
                    memo: 'Loan late fee / penalty expense',
                );
            }
            $lines[] = new JournalLineDraft(
                ledgerAccountId: $account->ledger_account_id,
                direction: NormalBalance::CREDIT,
                nativeAmount: $totalPaid->__toString(),
                currencyCode: $account->currency_code,
                memo: 'Debt repayment outflow',
            );

            $tx = $this->transactionPostingService->postCustomJournalTransaction($user, new CustomDomainTransactionDto(
                transactionType: TransactionType::DEBT_REPAYMENT,
                financialAccountId: $account->id,
                transactionDate: $paymentDate,
                amount: $totalPaid->__toString(),
                description: sprintf('Repayment (%s): %s', $paymentType->value, $locked->name),
                journalDraft: new JournalPostingDraft(
                    entryDate: $paymentDate,
                    description: sprintf('Repayment (%s): %s', $paymentType->value, $locked->name),
                    sourceType: 'liabilities',
                    sourceId: $locked->id,
                    lines: $lines,
                ),
                sourceModule: 'liabilities',
                sourceRecordId: $locked->id,
                payee: $locked->lender_name,
                notes: isset($data['notes']) ? (string) $data['notes'] : null,
            ));

            $payment = LiabilityPayment::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'liability_id' => $locked->id,
                'transaction_id' => $tx->id,
                'liability_schedule_id' => $scheduleRow?->id,
                'payment_date' => $paymentDate,
                'payment_type' => $paymentType,
                'total_paid' => $totalPaid->__toString(),
                'principal_component' => $principalComp->__toString(),
                'interest_component' => $interestComp->__toString(),
                'fee_component' => $feeComp->__toString(),
                'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
            ]);

            $newPrincipal = $principalOutstanding->minus($principalComp)->toScale(4, RoundingMode::HalfUp);
            $newUnpaidFees = $unpaidFees->minus($feeComp)->isNegative()
                ? BigDecimal::zero()->toScale(4, RoundingMode::HalfUp)
                : $unpaidFees->minus($feeComp)->toScale(4, RoundingMode::HalfUp);
            $newAccruedUnpaid = $dueInterestBaseline->minus($interestComp)->isNegative()
                ? BigDecimal::zero()->toScale(4, RoundingMode::HalfUp)
                : $dueInterestBaseline->minus($interestComp)->toScale(4, RoundingMode::HalfUp);

            $newStatus = $locked->status;
            if ($newPrincipal->isZero() && $newAccruedUnpaid->isZero() && $newUnpaidFees->isZero()) {
                $newStatus = $paymentType === PaymentType::EARLY_SETTLEMENT
                    ? LiabilityStatus::SETTLED_EARLY
                    : LiabilityStatus::PAID_OFF;
            }

            $locked->update([
                'principal_outstanding' => $newPrincipal->__toString(),
                'accrued_interest_unpaid' => $newAccruedUnpaid->__toString(),
                'unpaid_fees' => $newUnpaidFees->__toString(),
                'last_accrual_date' => $paymentDate > $locked->last_accrual_date->toDateString()
                    ? $paymentDate
                    : $locked->last_accrual_date->toDateString(),
                'status' => $newStatus,
            ]);

            if ($scheduleRow !== null) {
                $newPaid = BigDecimal::of($scheduleRow->paid_amount)->plus($totalPaid)->toScale(4, RoundingMode::HalfUp);
                $schedTotal = BigDecimal::of($scheduleRow->scheduled_total)->toScale(4, RoundingMode::HalfUp);
                $scheduleRow->update([
                    'paid_amount' => $newPaid->__toString(),
                    'status' => $newPaid->isGreaterThanOrEqualTo($schedTotal)
                        ? ScheduleStatus::PAID
                        : ScheduleStatus::PARTIAL,
                ]);
            }

            if ($paymentType === PaymentType::ADVANCE_PRINCIPAL && $newPrincipal->isPositive()) {
                $this->scheduleService->regenerateFutureSchedule($locked->refresh());
            }

            $this->auditLogger->record(
                eventType: 'liability.repayment_recorded',
                userId: $user->id,
                auditableType: LiabilityPayment::class,
                auditableId: $payment->id,
                newValues: [
                    'liability_id' => $locked->id,
                    'total_paid' => $totalPaid->__toString(),
                    'principal_component' => $principalComp->__toString(),
                    'interest_component' => $interestComp->__toString(),
                    'fee_component' => $feeComp->__toString(),
                ],
            );

            return $payment->refresh();
        });
    }

    public function voidRepayment(User $user, Liability $liability, LiabilityPayment $payment, string $reason): Liability
    {
        return DB::transaction(function () use ($user, $liability, $payment, $reason): Liability {
            /** @var Liability $locked */
            $locked = Liability::query()->withoutTenantScope()->lockForUpdate()->findOrFail($liability->id);
            if ($payment->liability_id !== $locked->id) {
                throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Payment does not belong to this liability.', 404);
            }

            /** @var Transaction $tx */
            $tx = Transaction::query()->withoutTenantScope()->findOrFail($payment->transaction_id);
            $this->transactionMutationService->void($user, $tx, $reason);

            $restoredPrincipal = BigDecimal::of($locked->principal_outstanding)
                ->plus($payment->principal_component)
                ->toScale(4, RoundingMode::HalfUp);
            $restoredInterest = BigDecimal::of($locked->accrued_interest_unpaid)
                ->plus($payment->interest_component)
                ->toScale(4, RoundingMode::HalfUp);
            $restoredFees = BigDecimal::of($locked->unpaid_fees)
                ->plus($payment->fee_component)
                ->toScale(4, RoundingMode::HalfUp);

            $locked->update([
                'principal_outstanding' => $restoredPrincipal->__toString(),
                'accrued_interest_unpaid' => $restoredInterest->__toString(),
                'unpaid_fees' => $restoredFees->__toString(),
                'status' => LiabilityStatus::ACTIVE,
            ]);

            if ($payment->liability_schedule_id !== null) {
                /** @var LiabilitySchedule|null $sched */
                $sched = LiabilitySchedule::query()->withoutTenantScope()->find($payment->liability_schedule_id);
                if ($sched !== null) {
                    $newPaid = BigDecimal::of($sched->paid_amount)->minus($payment->total_paid);
                    if ($newPaid->isNegative()) {
                        $newPaid = BigDecimal::zero();
                    }
                    $newPaid = $newPaid->toScale(4, RoundingMode::HalfUp);
                    $sched->update([
                        'paid_amount' => $newPaid->__toString(),
                        'status' => $newPaid->isPositive() ? ScheduleStatus::PARTIAL : ScheduleStatus::UPCOMING,
                    ]);
                }
            }

            $this->auditLogger->record(
                eventType: 'liability.repayment_voided',
                userId: $user->id,
                auditableType: Liability::class,
                auditableId: $locked->id,
                oldValues: [
                    'payment_id' => $payment->id,
                    'total_paid' => $payment->total_paid,
                    'principal_component' => $payment->principal_component,
                    'reason' => $reason,
                ],
            );

            $payment->delete();

            return $locked->refresh()->load(['schedules', 'payments']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, Liability $liability, array $data): Liability
    {
        $updates = array_filter([
            'name' => isset($data['name']) ? trim((string) $data['name']) : null,
            'lender_name' => array_key_exists('lender_name', $data) ? ($data['lender_name'] !== null ? trim((string) $data['lender_name']) : null) : null,
            'account_reference' => array_key_exists('account_reference', $data) ? ($data['account_reference'] !== null ? trim((string) $data['account_reference']) : null) : null,
            'prepayment_mode' => isset($data['prepayment_mode']) ? PrepaymentMode::from((string) $data['prepayment_mode']) : null,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : null,
        ], static fn (mixed $v): bool => $v !== null);

        $liability->update($updates);

        $this->auditLogger->record(
            eventType: 'liability.updated',
            userId: $user->id,
            auditableType: Liability::class,
            auditableId: $liability->id,
            newValues: $updates,
        );

        return $liability->refresh();
    }
}
