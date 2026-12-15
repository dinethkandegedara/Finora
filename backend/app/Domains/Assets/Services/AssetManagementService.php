<?php

declare(strict_types=1);

namespace App\Domains\Assets\Services;

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Assets\Enums\AssetStatus;
use App\Domains\Assets\Enums\AssetType;
use App\Domains\Assets\Enums\DepreciationMethod;
use App\Domains\Assets\Enums\PledgeStatus;
use App\Domains\Assets\Enums\ValuationMethod;
use App\Domains\Assets\Models\Asset;
use App\Domains\Assets\Models\AssetValuation;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Ledger\Services\LedgerPostingService;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Liabilities\Models\Liability;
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
use Illuminate\Support\Str;

class AssetManagementService
{
    public function __construct(
        private readonly LedgerPostingService $ledgerPostingService,
        private readonly SystemLedgerProvisioner $systemLedgerProvisioner,
        private readonly TransactionPostingService $transactionPostingService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Asset
    {
        $assetType = AssetType::from((string) $data['asset_type']);
        $linkedAccountId = isset($data['linked_financial_account_id']) ? (int) $data['linked_financial_account_id'] : null;

        // Anti-Double-Counting Guard: linked_financial_account_id ONLY allowed for investment securities & investment accounts
        if ($linkedAccountId !== null) {
            if (! $assetType->isInvestmentSecurity()) {
                throw new FinoraDomainException(
                    ErrorCode::VALIDATION_FAILED,
                    'linked_financial_account_id is only permitted for investment security assets (stock, bond, mutual_fund, cryptocurrency).',
                    422,
                );
            }
            /** @var FinancialAccount|null $linkedAcc */
            $linkedAcc = FinancialAccount::query()->withoutTenantScope()->where('user_id', $user->id)->find($linkedAccountId);
            if ($linkedAcc === null || $linkedAcc->account_type !== AccountType::INVESTMENT) {
                throw new FinoraDomainException(
                    ErrorCode::VALIDATION_FAILED,
                    'linked_financial_account_id must reference an investment-type financial account.',
                    422,
                );
            }
        }

        return DB::transaction(function () use ($user, $data, $assetType, $linkedAccountId): Asset {
            $profile = $user->financialProfile;
            $currency = strtoupper((string) ($data['currency_code'] ?? ($profile !== null ? $profile->base_currency_code : 'USD')));
            $acqCost = BigDecimal::of((string) $data['acquisition_cost'])->toScale(4, RoundingMode::HalfUp);
            $ownershipPct = BigDecimal::of((string) ($data['ownership_percentage'] ?? '100.000'))->toScale(3, RoundingMode::HalfUp);
            $acqDate = (string) ($data['acquisition_date'] ?? Carbon::today()->toDateString());
            $name = trim((string) $data['name']);
            $mode = (string) ($data['acquisition_mode'] ?? 'existing_owned');

            $ledgerAccount = LedgerAccount::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'code' => 'AST-'.strtoupper(Str::random(8)),
                'name' => 'Asset: '.$name,
                'account_type' => LedgerAccountType::ASSET,
                'normal_balance' => NormalBalance::DEBIT,
                'currency_code' => $currency,
                'system_key' => null,
                'is_system' => false,
                'is_active' => true,
            ]);

            $asset = Asset::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'ledger_account_id' => $ledgerAccount->id,
                'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
                'linked_financial_account_id' => $linkedAccountId,
                'name' => $name,
                'asset_type' => $assetType,
                'currency_code' => $currency,
                'acquisition_date' => $acqDate,
                'acquisition_cost' => $acqCost->__toString(),
                'current_valuation' => $acqCost->__toString(),
                'last_valued_at' => $acqDate,
                'ownership_percentage' => $ownershipPct->__toString(),
                'depreciation_method' => DepreciationMethod::from((string) ($data['depreciation_method'] ?? DepreciationMethod::NONE->value)),
                'useful_life_months' => isset($data['useful_life_months']) ? (int) $data['useful_life_months'] : null,
                'salvage_value' => BigDecimal::of((string) ($data['salvage_value'] ?? '0'))->toScale(4, RoundingMode::HalfUp)->__toString(),
                'is_liquid' => array_key_exists('is_liquid', $data) ? (bool) $data['is_liquid'] : $assetType->isInvestmentSecurity(),
                'pledge_status' => PledgeStatus::FREE,
                'status' => AssetStatus::ACTIVE,
                'metadata' => isset($data['metadata']) && is_array($data['metadata']) ? $data['metadata'] : null,
                'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
            ]);

            AssetValuation::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'asset_id' => $asset->id,
                'valuation_date' => $acqDate,
                'valued_amount' => $acqCost->__toString(),
                'valuation_method' => ValuationMethod::ACQUISITION,
                'notes' => 'Initial acquisition cost',
            ]);

            // Capitalized value = acquisition_cost * (ownership_percentage / 100)
            $capitalizedAmount = $acqCost->multipliedBy($ownershipPct)
                ->dividedBy('100', 4, RoundingMode::HalfUp);

            if ($capitalizedAmount->isPositive()) {
                if ($mode === 'cash_purchase') {
                    /** @var FinancialAccount|null $payAcc */
                    $payAcc = FinancialAccount::query()
                        ->withoutTenantScope()
                        ->where('user_id', $user->id)
                        ->find((int) ($data['payment_account_id'] ?? 0));
                    if ($payAcc === null) {
                        throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'payment_account_id is required for cash_purchase.', 422);
                    }

                    $this->transactionPostingService->postCustomJournalTransaction($user, new CustomDomainTransactionDto(
                        transactionType: TransactionType::ASSET_PURCHASE,
                        financialAccountId: $payAcc->id,
                        transactionDate: $acqDate,
                        amount: $capitalizedAmount->__toString(),
                        description: 'Asset purchase: '.$name,
                        journalDraft: new JournalPostingDraft(
                            entryDate: $acqDate,
                            description: 'Asset purchase: '.$name,
                            sourceType: 'assets',
                            sourceId: $asset->id,
                            lines: [
                                new JournalLineDraft(
                                    ledgerAccountId: $ledgerAccount->id,
                                    direction: NormalBalance::DEBIT,
                                    nativeAmount: $capitalizedAmount->__toString(),
                                    currencyCode: $currency,
                                    memo: 'Asset capitalized',
                                ),
                                new JournalLineDraft(
                                    ledgerAccountId: $payAcc->ledger_account_id,
                                    direction: NormalBalance::CREDIT,
                                    nativeAmount: $capitalizedAmount->__toString(),
                                    currencyCode: $payAcc->currency_code,
                                    memo: 'Cash paid for asset',
                                ),
                            ],
                        ),
                        sourceModule: 'assets',
                        sourceRecordId: $asset->id,
                    ));
                } elseif ($mode === 'financed_purchase') {
                    /** @var Liability|null $liability */
                    $liability = Liability::query()
                        ->withoutTenantScope()
                        ->where('user_id', $user->id)
                        ->find((int) ($data['linked_liability_id'] ?? 0));
                    if ($liability === null) {
                        throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'linked_liability_id is required for financed_purchase.', 422);
                    }

                    $downPayment = BigDecimal::of((string) ($data['down_payment_amount'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
                    $financedAmount = $capitalizedAmount->minus($downPayment)->toScale(4, RoundingMode::HalfUp);
                    if ($financedAmount->isNegative()) {
                        throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Down payment cannot exceed capitalized asset cost.', 422);
                    }

                    $lines = [
                        new JournalLineDraft(
                            ledgerAccountId: $ledgerAccount->id,
                            direction: NormalBalance::DEBIT,
                            nativeAmount: $capitalizedAmount->__toString(),
                            currencyCode: $currency,
                            memo: 'Financed asset capitalized',
                        ),
                    ];

                    $payAcc = null;
                    if ($downPayment->isPositive()) {
                        /** @var FinancialAccount|null $payAcc */
                        $payAcc = FinancialAccount::query()
                            ->withoutTenantScope()
                            ->where('user_id', $user->id)
                            ->find((int) ($data['payment_account_id'] ?? 0));
                        if ($payAcc === null) {
                            throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'payment_account_id is required when down_payment_amount > 0.', 422);
                        }
                        $lines[] = new JournalLineDraft(
                            ledgerAccountId: $payAcc->ledger_account_id,
                            direction: NormalBalance::CREDIT,
                            nativeAmount: $downPayment->__toString(),
                            currencyCode: $payAcc->currency_code,
                            memo: 'Asset down payment',
                        );
                    }

                    if ($financedAmount->isPositive()) {
                        $lines[] = new JournalLineDraft(
                            ledgerAccountId: $liability->ledger_account_id,
                            direction: NormalBalance::CREDIT,
                            nativeAmount: $financedAmount->__toString(),
                            currencyCode: $liability->currency_code,
                            memo: 'Asset financed via liability',
                        );
                    }

                    if ($payAcc !== null) {
                        $this->transactionPostingService->postCustomJournalTransaction($user, new CustomDomainTransactionDto(
                            transactionType: TransactionType::ASSET_PURCHASE,
                            financialAccountId: $payAcc->id,
                            transactionDate: $acqDate,
                            amount: $downPayment->__toString(),
                            description: 'Financed asset purchase: '.$name,
                            journalDraft: new JournalPostingDraft(
                                entryDate: $acqDate,
                                description: 'Financed asset purchase: '.$name,
                                sourceType: 'assets',
                                sourceId: $asset->id,
                                lines: $lines,
                            ),
                            sourceModule: 'assets',
                            sourceRecordId: $asset->id,
                        ));
                    } else {
                        $this->ledgerPostingService->post($user, new JournalPostingDraft(
                            entryDate: $acqDate,
                            description: 'Financed asset purchase: '.$name,
                            sourceType: 'assets',
                            sourceId: $asset->id,
                            lines: $lines,
                        ));
                    }

                    $liability->update(['linked_asset_id' => $asset->id]);
                } else {
                    // existing_owned: DR Asset / CR OpeningBalanceEquity
                    $openingEquity = $this->systemLedgerProvisioner->getSystemAccount($user, SystemLedgerKey::OPENING_BALANCE_EQUITY);
                    $this->ledgerPostingService->post($user, new JournalPostingDraft(
                        entryDate: $acqDate,
                        description: 'Opening balance for existing asset: '.$name,
                        sourceType: 'assets',
                        sourceId: $asset->id,
                        lines: [
                            new JournalLineDraft(
                                ledgerAccountId: $ledgerAccount->id,
                                direction: NormalBalance::DEBIT,
                                nativeAmount: $capitalizedAmount->__toString(),
                                currencyCode: $currency,
                                memo: 'Existing asset opening value',
                            ),
                            new JournalLineDraft(
                                ledgerAccountId: $openingEquity->id,
                                direction: NormalBalance::CREDIT,
                                nativeAmount: $capitalizedAmount->__toString(),
                                currencyCode: $currency,
                                memo: 'Opening balance equity offset',
                            ),
                        ],
                    ));
                }
            }

            $this->auditLogger->record(
                eventType: 'asset.created',
                userId: $user->id,
                auditableType: Asset::class,
                auditableId: $asset->id,
                newValues: [
                    'name' => $name,
                    'asset_type' => $assetType->value,
                    'acquisition_cost' => $acqCost->__toString(),
                    'ownership_percentage' => $ownershipPct->__toString(),
                    'acquisition_mode' => $mode,
                ],
            );

            return $asset->refresh()->load(['valuations', 'linkedLiabilities', 'investmentHolding']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, Asset $asset, array $data): Asset
    {
        $updates = [];
        if (isset($data['name'])) {
            $updates['name'] = trim((string) $data['name']);
        }
        if (array_key_exists('category_id', $data)) {
            $updates['category_id'] = $data['category_id'] !== null ? (int) $data['category_id'] : null;
        }
        if (isset($data['ownership_percentage'])) {
            $updates['ownership_percentage'] = BigDecimal::of((string) $data['ownership_percentage'])->toScale(3, RoundingMode::HalfUp)->__toString();
        }
        if (isset($data['depreciation_method'])) {
            $updates['depreciation_method'] = DepreciationMethod::from((string) $data['depreciation_method']);
        }
        if (array_key_exists('useful_life_months', $data)) {
            $updates['useful_life_months'] = $data['useful_life_months'] !== null ? (int) $data['useful_life_months'] : null;
        }
        if (isset($data['salvage_value'])) {
            $updates['salvage_value'] = BigDecimal::of((string) $data['salvage_value'])->toScale(4, RoundingMode::HalfUp)->__toString();
        }
        if (array_key_exists('is_liquid', $data)) {
            $updates['is_liquid'] = (bool) $data['is_liquid'];
        }
        if (array_key_exists('metadata', $data)) {
            $updates['metadata'] = is_array($data['metadata']) ? $data['metadata'] : null;
        }
        if (array_key_exists('notes', $data)) {
            $updates['notes'] = $data['notes'] !== null ? (string) $data['notes'] : null;
        }

        if ($updates !== []) {
            $asset->update($updates);
            $this->auditLogger->record(
                eventType: 'asset.updated',
                userId: $user->id,
                auditableType: Asset::class,
                auditableId: $asset->id,
                newValues: $updates,
            );
        }

        return $asset->refresh()->load(['valuations', 'linkedLiabilities', 'investmentHolding']);
    }
}
