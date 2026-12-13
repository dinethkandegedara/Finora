<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Services;

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Enums\ReconciliationStatus;
use App\Domains\Accounts\Models\AccountReconciliation;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Models\JournalLine;
use App\Domains\Ledger\Models\LedgerAccount;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountManagementService
{
    public function __construct(
        private readonly SystemLedgerProvisioner $ledgerProvisioner,
        private readonly LedgerPostingService $postingService,
        private readonly ExchangeRateResolverService $fxResolver,
        private readonly MoneyMathService $moneyMath,
        private readonly AccountMetricsService $metricsService,
        private readonly AccountSummaryService $summaryService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): FinancialAccount
    {
        return DB::transaction(function () use ($user, $data): FinancialAccount {
            $accountType = AccountType::from((string) $data['account_type']);
            $ledgerType = $accountType->ledgerAccountType();
            $currencyCode = strtoupper(trim((string) $data['currency_code']));
            $name = trim((string) $data['name']);
            $openingDate = (string) ($data['opening_balance_date'] ?? now()->toDateString());
            $openingBalance = MoneyMathService::normalizeDecimal((string) ($data['opening_balance'] ?? '0.0000'), 4);
            $openingFxOverride = isset($data['opening_fx_rate']) && is_string($data['opening_fx_rate']) && trim($data['opening_fx_rate']) !== ''
                ? trim($data['opening_fx_rate'])
                : null;

            $ledgerAccount = LedgerAccount::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'code' => 'FA-'.strtoupper(Str::random(10)),
                'name' => $name,
                'account_type' => $ledgerType,
                'normal_balance' => $ledgerType->normalBalance(),
                'currency_code' => $currencyCode,
                'system_key' => null,
                'is_system' => false,
                'is_active' => true,
            ]);

            $account = FinancialAccount::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'ledger_account_id' => $ledgerAccount->id,
                'name' => $name,
                'account_type' => $accountType,
                'currency_code' => $currencyCode,
                'institution_name' => isset($data['institution_name']) && is_string($data['institution_name']) ? trim($data['institution_name']) : null,
                'account_number_masked' => isset($data['account_number_masked']) && is_string($data['account_number_masked']) ? trim($data['account_number_masked']) : null,
                'opening_balance' => $openingBalance,
                'opening_balance_date' => $openingDate,
                'current_balance' => '0.0000',
                'include_in_net_worth' => array_key_exists('include_in_net_worth', $data) ? (bool) $data['include_in_net_worth'] : true,
                'include_in_budget_pool' => array_key_exists('include_in_budget_pool', $data) ? (bool) $data['include_in_budget_pool'] : $accountType->defaultIncludeInBudgetPool(),
                'is_liquid' => array_key_exists('is_liquid', $data) ? (bool) $data['is_liquid'] : $accountType->defaultIsLiquid(),
                'metadata' => $this->metricsService->sanitizeMetadata(
                    $accountType,
                    isset($data['metadata']) && is_array($data['metadata']) ? $data['metadata'] : null,
                ),
                'color_token' => isset($data['color_token']) && is_string($data['color_token']) ? trim($data['color_token']) : null,
                'icon_key' => isset($data['icon_key']) && is_string($data['icon_key']) ? trim($data['icon_key']) : null,
                'sort_order' => isset($data['sort_order']) ? (int) $data['sort_order'] : 0,
                'is_archived' => false,
                'archived_at' => null,
            ]);

            $openingDec = BigDecimal::of($openingBalance);
            if (! $openingDec->isZero()) {
                $this->postOpeningBalance($user, $account, $ledgerAccount, $openingDec, $openingDate, $openingFxOverride);
            }

            $this->summaryService->invalidateForUser($user->id);

            return $account->refresh()->load('ledgerAccount');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, FinancialAccount $account, array $data): FinancialAccount
    {
        $hasLedgerLines = JournalLine::query()
            ->withoutTenantScope()
            ->where('ledger_account_id', $account->ledger_account_id)
            ->exists();

        if ($hasLedgerLines) {
            if (isset($data['currency_code']) && strtoupper((string) $data['currency_code']) !== $account->currency_code) {
                throw new FinoraDomainException(
                    ErrorCode::ACCOUNT_IMMUTABLE_PROPERTY,
                    'Currency cannot be changed after ledger postings exist for this account.',
                    422,
                    ['currency_code' => ['Currency is locked because this account has posted ledger history.']],
                );
            }

            if (isset($data['account_type']) && (string) $data['account_type'] !== $account->account_type->value) {
                throw new FinoraDomainException(
                    ErrorCode::ACCOUNT_IMMUTABLE_PROPERTY,
                    'Account type cannot be changed after ledger postings exist for this account.',
                    422,
                    ['account_type' => ['Account type is locked because this account has posted ledger history.']],
                );
            }
        }

        return DB::transaction(function () use ($user, $account, $data): FinancialAccount {
            $updatable = array_intersect_key($data, array_flip([
                'name',
                'institution_name',
                'account_number_masked',
                'include_in_net_worth',
                'include_in_budget_pool',
                'is_liquid',
                'metadata',
                'color_token',
                'icon_key',
                'sort_order',
                'currency_code',
                'account_type',
            ]));

            if (array_key_exists('metadata', $updatable)) {
                $targetType = isset($updatable['account_type'])
                    ? AccountType::from((string) $updatable['account_type'])
                    : $account->account_type;
                $updatable['metadata'] = $this->metricsService->sanitizeMetadata(
                    $targetType,
                    is_array($updatable['metadata']) ? $updatable['metadata'] : null,
                );
            }

            if ($updatable !== []) {
                $account->fill($updatable)->save();
            }

            if (isset($data['name']) && is_string($data['name'])) {
                $account->ledgerAccount()->update(['name' => trim($data['name'])]);
            }

            $this->summaryService->invalidateForUser($user->id);

            return $account->refresh()->load('ledgerAccount');
        });
    }

    public function archive(User $user, FinancialAccount $account, bool $forceWithNonZeroBalance = false): FinancialAccount
    {
        $hasActiveRecon = AccountReconciliation::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('financial_account_id', $account->id)
            ->where('status', ReconciliationStatus::IN_PROGRESS->value)
            ->exists();

        if ($hasActiveRecon) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Cannot archive an account while a statement reconciliation is in progress.',
                409,
                ['reconciliation' => ['Complete or cancel the in-progress reconciliation before archiving.']],
            );
        }

        if (BigDecimal::of($account->current_balance)->compareTo(BigDecimal::zero()) !== 0 && ! $forceWithNonZeroBalance) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Account has a non-zero balance. Explicit confirmation is required to archive it.',
                422,
                ['force_archive_with_nonzero_balance' => ['Confirm archival of non-zero balance account.']],
            );
        }

        return DB::transaction(function () use ($user, $account): FinancialAccount {
            $account->forceFill([
                'is_archived' => true,
                'archived_at' => now(),
            ])->save();

            $account->ledgerAccount()->update(['is_active' => false]);

            $this->auditLogger->record(
                eventType: 'account.archived',
                userId: $user->id,
                auditableType: FinancialAccount::class,
                auditableId: $account->id,
                newValues: ['current_balance' => $account->current_balance],
            );

            $this->summaryService->invalidateForUser($user->id);

            return $account->refresh()->load('ledgerAccount');
        });
    }

    public function unarchive(User $user, FinancialAccount $account): FinancialAccount
    {
        return DB::transaction(function () use ($user, $account): FinancialAccount {
            $account->forceFill([
                'is_archived' => false,
                'archived_at' => null,
            ])->save();

            $account->ledgerAccount()->update(['is_active' => true]);

            $this->auditLogger->record(
                eventType: 'account.unarchived',
                userId: $user->id,
                auditableType: FinancialAccount::class,
                auditableId: $account->id,
            );

            $this->summaryService->invalidateForUser($user->id);

            return $account->refresh()->load('ledgerAccount');
        });
    }

    public function delete(User $user, FinancialAccount $account): void
    {
        $hasLedgerLines = JournalLine::query()
            ->withoutTenantScope()
            ->where('ledger_account_id', $account->ledger_account_id)
            ->exists();

        $hasReconciliations = AccountReconciliation::query()
            ->withoutTenantScope()
            ->where('financial_account_id', $account->id)
            ->exists();

        if ($hasLedgerLines || $hasReconciliations) {
            throw new FinoraDomainException(
                ErrorCode::ACCOUNT_HAS_HISTORY_ARCHIVE_INSTEAD,
                'Accounts with posted ledger history or reconciliations cannot be deleted. Archive the account instead.',
                409,
            );
        }

        DB::transaction(function () use ($user, $account): void {
            $ledgerAccountId = $account->ledger_account_id;
            $accountId = $account->id;
            $accountName = $account->name;

            $account->delete();

            LedgerAccount::query()
                ->withoutTenantScope()
                ->where('id', $ledgerAccountId)
                ->delete();

            $this->auditLogger->record(
                eventType: 'account.deleted',
                userId: $user->id,
                auditableType: FinancialAccount::class,
                auditableId: $accountId,
                oldValues: ['name' => $accountName],
            );

            $this->summaryService->invalidateForUser($user->id);
        });
    }

    private function postOpeningBalance(
        User $user,
        FinancialAccount $account,
        LedgerAccount $ledgerAccount,
        BigDecimal $openingDec,
        string $openingDate,
        ?string $openingFxOverride,
    ): void {
        $equityAccount = $this->ledgerProvisioner->getSystemAccount($user, SystemLedgerKey::OPENING_BALANCE_EQUITY);

        $baseCurrencyRaw = $user->financialProfile()->value('base_currency_code');
        $baseCurrencyCode = is_string($baseCurrencyRaw) && strlen($baseCurrencyRaw) === 3 ? $baseCurrencyRaw : 'USD';

        $nativeScale = (int) (Currency::query()->where('code', $account->currency_code)->value('decimal_digits') ?? 2);
        $baseScale = (int) (Currency::query()->where('code', $baseCurrencyCode)->value('decimal_digits') ?? 2);

        $absNative = (string) $openingDec->abs()->toScale(4);
        $fx = $this->fxResolver->resolve($user->id, $account->currency_code, $baseCurrencyCode, $openingDate, $openingFxOverride);
        $baseEquivalent = $this->moneyMath->convert(
            new MoneyValue($absNative, $account->currency_code, $nativeScale),
            $baseCurrencyCode,
            $baseScale,
            $fx->rate,
        );

        $isAsset = $ledgerAccount->account_type === LedgerAccountType::ASSET;
        $isPositive = $openingDec->isPositive();

        // Asset positive or Liability negative -> DR Account / CR Opening Balance Equity
        // Liability positive (CC debt) or Asset negative (overdraft) -> DR Opening Balance Equity / CR Account
        $debitAccount = ($isAsset && $isPositive) || (! $isAsset && ! $isPositive);

        $accountLine = new JournalLineDraft(
            ledgerAccountId: $ledgerAccount->id,
            direction: $debitAccount ? NormalBalance::DEBIT : NormalBalance::CREDIT,
            nativeAmount: $absNative,
            currencyCode: $account->currency_code,
            fxRateOverride: $fx->rate,
            memo: 'Opening balance',
            baseAmountOverride: $baseEquivalent->amount,
        );

        $equityLine = new JournalLineDraft(
            ledgerAccountId: $equityAccount->id,
            direction: $debitAccount ? NormalBalance::CREDIT : NormalBalance::DEBIT,
            nativeAmount: $baseEquivalent->amount,
            currencyCode: $baseCurrencyCode,
            fxRateOverride: '1.0000000000',
            memo: 'Opening balance equity offset',
            baseAmountOverride: $baseEquivalent->amount,
        );

        $this->postingService->post(
            $user,
            new JournalPostingDraft(
                entryDate: $openingDate,
                description: sprintf('Opening balance for %s', $account->name),
                sourceType: 'account_opening_balance',
                sourceId: $account->id,
                lines: [$accountLine, $equityLine],
            ),
        );
    }
}
