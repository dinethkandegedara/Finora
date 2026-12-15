<?php

declare(strict_types=1);

namespace App\Domains\Assets\Services;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Assets\Enums\AssetStatus;
use App\Domains\Assets\Enums\AssetType;
use App\Domains\Assets\Enums\CostBasisMethod;
use App\Domains\Assets\Enums\DepreciationMethod;
use App\Domains\Assets\Enums\PledgeStatus;
use App\Domains\Assets\Enums\ValuationMethod;
use App\Domains\Assets\Models\Asset;
use App\Domains\Assets\Models\InvestmentHolding;
use App\Domains\Assets\Models\InvestmentLot;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Transactions\DTOs\CustomDomainTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\TransactionPostingService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvestmentPortfolioService
{
    public function __construct(
        private readonly AssetValuationService $valuationService,
        private readonly SystemLedgerProvisioner $systemLedgerProvisioner,
        private readonly TransactionPostingService $transactionPostingService,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listHoldings(User $user): array
    {
        $holdings = InvestmentHolding::query()
            ->withoutTenantScope()
            ->with(['asset', 'lots' => fn ($q) => $q->orderBy('lot_date')->orderBy('id')])
            ->where('user_id', $user->id)
            ->orderBy('ticker_symbol')
            ->get();

        return $holdings->map(fn (InvestmentHolding $h): array => $this->serializeHolding($h))->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function buy(User $user, array $data): InvestmentHolding
    {
        return DB::transaction(function () use ($user, $data): InvestmentHolding {
            /** @var FinancialAccount|null $payAcc */
            $payAcc = FinancialAccount::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->find((int) $data['financial_account_id']);
            if ($payAcc === null) {
                throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Funding account not found.', 404);
            }

            $qty = BigDecimal::of((string) $data['quantity'])->toScale(10, RoundingMode::HalfUp);
            $unitPrice = BigDecimal::of((string) $data['unit_price'])->toScale(8, RoundingMode::HalfUp);
            $fees = BigDecimal::of((string) ($data['fees_amount'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
            $tradeDate = (string) ($data['trade_date'] ?? Carbon::today()->toDateString());

            if (! $qty->isPositive() || ! $unitPrice->isPositive()) {
                throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Quantity and unit price must be strictly positive.', 422);
            }

            $totalCost = $qty->multipliedBy($unitPrice)->plus($fees)->toScale(4, RoundingMode::HalfUp);
            $effectiveUnitCost = $totalCost->dividedBy($qty, 8, RoundingMode::HalfUp);

            /** @var InvestmentHolding|null $holding */
            $holding = null;
            if (isset($data['holding_id'])) {
                $holding = InvestmentHolding::query()
                    ->withoutTenantScope()
                    ->with('asset')
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->find((int) $data['holding_id']);
                if ($holding === null) {
                    throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Investment holding not found.', 404);
                }
            }

            if ($holding === null) {
                $assetType = AssetType::from((string) ($data['asset_type'] ?? AssetType::STOCK->value));
                if (! $assetType->isInvestmentSecurity()) {
                    throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Investment holdings must be stock, bond, mutual_fund, or cryptocurrency.', 422);
                }
                $currency = strtoupper((string) ($data['currency_code'] ?? $payAcc->currency_code));
                $name = trim((string) ($data['name'] ?? ($data['ticker_symbol'] ?? 'Investment Holding')));

                $ledger = LedgerAccount::query()->withoutTenantScope()->create([
                    'user_id' => $user->id,
                    'code' => 'INV-'.strtoupper(Str::random(8)),
                    'name' => 'Investment: '.$name,
                    'account_type' => LedgerAccountType::ASSET,
                    'normal_balance' => NormalBalance::DEBIT,
                    'currency_code' => $currency,
                    'system_key' => null,
                    'is_system' => false,
                    'is_active' => true,
                ]);

                $asset = Asset::query()->withoutTenantScope()->create([
                    'user_id' => $user->id,
                    'ledger_account_id' => $ledger->id,
                    'linked_financial_account_id' => $payAcc->account_type->value === 'investment' ? $payAcc->id : null,
                    'name' => $name,
                    'asset_type' => $assetType,
                    'currency_code' => $currency,
                    'acquisition_date' => $tradeDate,
                    'acquisition_cost' => $totalCost->__toString(),
                    'current_valuation' => $totalCost->__toString(),
                    'last_valued_at' => $tradeDate,
                    'ownership_percentage' => '100.000',
                    'depreciation_method' => DepreciationMethod::NONE,
                    'salvage_value' => '0.0000',
                    'is_liquid' => true,
                    'pledge_status' => PledgeStatus::FREE,
                    'status' => AssetStatus::ACTIVE,
                ]);

                $holding = InvestmentHolding::query()->withoutTenantScope()->create([
                    'user_id' => $user->id,
                    'asset_id' => $asset->id,
                    'ticker_symbol' => isset($data['ticker_symbol']) ? strtoupper(trim((string) $data['ticker_symbol'])) : null,
                    'exchange_name' => isset($data['exchange_name']) ? trim((string) $data['exchange_name']) : null,
                    'cost_basis_method' => CostBasisMethod::from((string) ($data['cost_basis_method'] ?? CostBasisMethod::FIFO->value)),
                    'total_quantity' => '0.0000000000',
                    'average_unit_cost' => '0.00000000',
                    'latest_unit_price' => $unitPrice->__toString(),
                    'price_updated_at' => now(),
                ]);
                $holding->setRelation('asset', $asset);
            }

            $asset = $holding->asset;

            $tx = $this->transactionPostingService->postCustomJournalTransaction($user, new CustomDomainTransactionDto(
                transactionType: TransactionType::INVESTMENT_BUY,
                financialAccountId: $payAcc->id,
                transactionDate: $tradeDate,
                amount: $totalCost->__toString(),
                description: sprintf('Buy %s %s', $qty->strippedOfTrailingZeros()->__toString(), $holding->ticker_symbol ?? $asset->name),
                journalDraft: new JournalPostingDraft(
                    entryDate: $tradeDate,
                    description: sprintf('Buy %s %s', $qty->strippedOfTrailingZeros()->__toString(), $holding->ticker_symbol ?? $asset->name),
                    sourceType: 'investment_holdings',
                    sourceId: $holding->id,
                    lines: [
                        new JournalLineDraft(
                            ledgerAccountId: $asset->ledger_account_id,
                            direction: NormalBalance::DEBIT,
                            nativeAmount: $totalCost->__toString(),
                            currencyCode: $asset->currency_code,
                            memo: 'Investment purchase cost basis',
                        ),
                        new JournalLineDraft(
                            ledgerAccountId: $payAcc->ledger_account_id,
                            direction: NormalBalance::CREDIT,
                            nativeAmount: $totalCost->__toString(),
                            currencyCode: $payAcc->currency_code,
                            memo: 'Cash outflow for investment buy',
                        ),
                    ],
                ),
                sourceModule: 'investment_holdings',
                sourceRecordId: $holding->id,
            ));

            InvestmentLot::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'investment_holding_id' => $holding->id,
                'transaction_id' => $tx->id,
                'lot_date' => $tradeDate,
                'quantity' => $qty->__toString(),
                'remaining_quantity' => $qty->__toString(),
                'unit_cost' => $effectiveUnitCost->__toString(),
                'fees_amount' => $fees->__toString(),
            ]);

            $prevQty = BigDecimal::of($holding->total_quantity)->toScale(10, RoundingMode::HalfUp);
            $prevAvg = BigDecimal::of($holding->average_unit_cost)->toScale(8, RoundingMode::HalfUp);
            $newQty = $prevQty->plus($qty)->toScale(10, RoundingMode::HalfUp);
            $newAvg = $prevQty->multipliedBy($prevAvg)->plus($totalCost)->dividedBy($newQty, 8, RoundingMode::HalfUp);
            $newMarketValue = $newQty->multipliedBy($unitPrice)->toScale(4, RoundingMode::HalfUp);

            $holding->update([
                'total_quantity' => $newQty->__toString(),
                'average_unit_cost' => $newAvg->__toString(),
                'latest_unit_price' => $unitPrice->__toString(),
                'price_updated_at' => now(),
            ]);

            $asset->update([
                'current_valuation' => $newMarketValue->__toString(),
                'last_valued_at' => $tradeDate,
            ]);

            return $holding->refresh()->load(['asset', 'lots']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function sell(User $user, InvestmentHolding $holding, array $data): array
    {
        return DB::transaction(function () use ($user, $holding, $data): array {
            /** @var InvestmentHolding $locked */
            $locked = InvestmentHolding::query()->withoutTenantScope()->with('asset')->lockForUpdate()->findOrFail($holding->id);

            /** @var FinancialAccount|null $recAcc */
            $recAcc = FinancialAccount::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->find((int) $data['financial_account_id']);
            if ($recAcc === null) {
                throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Receiving account not found.', 404);
            }

            $sellQty = BigDecimal::of((string) $data['quantity'])->toScale(10, RoundingMode::HalfUp);
            $sellPrice = BigDecimal::of((string) $data['unit_price'])->toScale(8, RoundingMode::HalfUp);
            $fees = BigDecimal::of((string) ($data['fees_amount'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
            $tradeDate = (string) ($data['trade_date'] ?? Carbon::today()->toDateString());
            $totalQty = BigDecimal::of($locked->total_quantity)->toScale(10, RoundingMode::HalfUp);

            if (! $sellQty->isPositive() || $sellQty->isGreaterThan($totalQty)) {
                throw new FinoraDomainException(
                    ErrorCode::VALIDATION_FAILED,
                    'Sell quantity exceeds available holding quantity.',
                    422,
                );
            }

            $netProceeds = $sellQty->multipliedBy($sellPrice)->minus($fees)->toScale(4, RoundingMode::HalfUp);
            if ($netProceeds->isNegative()) {
                throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Net proceeds cannot be negative.', 422);
            }

            // Compute exact cost basis relieved (FIFO vs Weighted Average)
            $costBasisRelieved = BigDecimal::zero();
            $remainingToSell = $sellQty;

            $openLots = InvestmentLot::query()
                ->withoutTenantScope()
                ->where('investment_holding_id', $locked->id)
                ->where('remaining_quantity', '>', 0)
                ->orderBy('lot_date')
                ->orderBy('id')
                ->get();

            if ($locked->cost_basis_method === CostBasisMethod::WEIGHTED_AVERAGE) {
                $costBasisRelieved = $sellQty->multipliedBy($locked->average_unit_cost)->toScale(4, RoundingMode::HalfUp);
                foreach ($openLots as $lot) {
                    if (! $remainingToSell->isPositive()) {
                        break;
                    }
                    $lotRem = BigDecimal::of($lot->remaining_quantity)->toScale(10, RoundingMode::HalfUp);
                    $consume = $lotRem->isGreaterThanOrEqualTo($remainingToSell) ? $remainingToSell : $lotRem;
                    $lot->update(['remaining_quantity' => $lotRem->minus($consume)->toScale(10, RoundingMode::HalfUp)->__toString()]);
                    $remainingToSell = $remainingToSell->minus($consume)->toScale(10, RoundingMode::HalfUp);
                }
            } else {
                // FIFO: consume oldest lots first
                foreach ($openLots as $lot) {
                    if (! $remainingToSell->isPositive()) {
                        break;
                    }
                    $lotRem = BigDecimal::of($lot->remaining_quantity)->toScale(10, RoundingMode::HalfUp);
                    $consume = $lotRem->isGreaterThanOrEqualTo($remainingToSell) ? $remainingToSell : $lotRem;
                    $costBasisRelieved = $costBasisRelieved->plus($consume->multipliedBy($lot->unit_cost));
                    $lot->update(['remaining_quantity' => $lotRem->minus($consume)->toScale(10, RoundingMode::HalfUp)->__toString()]);
                    $remainingToSell = $remainingToSell->minus($consume)->toScale(10, RoundingMode::HalfUp);
                }
                $costBasisRelieved = $costBasisRelieved->toScale(4, RoundingMode::HalfUp);
            }

            $realizedGainLoss = $netProceeds->minus($costBasisRelieved)->toScale(4, RoundingMode::HalfUp);
            $asset = $locked->asset;

            $lines = [
                new JournalLineDraft(
                    ledgerAccountId: $recAcc->ledger_account_id,
                    direction: NormalBalance::DEBIT,
                    nativeAmount: $netProceeds->__toString(),
                    currencyCode: $recAcc->currency_code,
                    memo: 'Net proceeds from investment sale',
                ),
                new JournalLineDraft(
                    ledgerAccountId: $asset->ledger_account_id,
                    direction: NormalBalance::CREDIT,
                    nativeAmount: $costBasisRelieved->__toString(),
                    currencyCode: $asset->currency_code,
                    memo: 'Cost basis relieved on sale',
                ),
            ];

            if ($realizedGainLoss->isPositive()) {
                $gainAcct = $this->systemLedgerProvisioner->getSystemAccount($user, SystemLedgerKey::REALIZED_CAPITAL_GAIN);
                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $gainAcct->id,
                    direction: NormalBalance::CREDIT,
                    nativeAmount: $realizedGainLoss->__toString(),
                    currencyCode: $asset->currency_code,
                    memo: 'Realized capital gain',
                );
            } elseif ($realizedGainLoss->isNegative()) {
                $lossAcct = $this->systemLedgerProvisioner->getSystemAccount($user, SystemLedgerKey::REALIZED_CAPITAL_LOSS);
                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $lossAcct->id,
                    direction: NormalBalance::DEBIT,
                    nativeAmount: $realizedGainLoss->abs()->__toString(),
                    currencyCode: $asset->currency_code,
                    memo: 'Realized capital loss',
                );
            }

            $this->transactionPostingService->postCustomJournalTransaction($user, new CustomDomainTransactionDto(
                transactionType: TransactionType::INVESTMENT_SELL,
                financialAccountId: $recAcc->id,
                transactionDate: $tradeDate,
                amount: $netProceeds->__toString(),
                description: sprintf('Sell %s %s', $sellQty->strippedOfTrailingZeros()->__toString(), $locked->ticker_symbol ?? $asset->name),
                journalDraft: new JournalPostingDraft(
                    entryDate: $tradeDate,
                    description: sprintf('Sell %s %s', $sellQty->strippedOfTrailingZeros()->__toString(), $locked->ticker_symbol ?? $asset->name),
                    sourceType: 'investment_holdings',
                    sourceId: $locked->id,
                    lines: $lines,
                ),
                sourceModule: 'investment_holdings',
                sourceRecordId: $locked->id,
            ));

            $newTotalQty = $totalQty->minus($sellQty)->toScale(10, RoundingMode::HalfUp);
            $newMarketVal = $newTotalQty->multipliedBy($sellPrice)->toScale(4, RoundingMode::HalfUp);

            $locked->update([
                'total_quantity' => $newTotalQty->__toString(),
                'latest_unit_price' => $sellPrice->__toString(),
                'price_updated_at' => now(),
            ]);
            $asset->update([
                'current_valuation' => $newMarketVal->__toString(),
                'last_valued_at' => $tradeDate,
            ]);

            return [
                'holding' => $this->serializeHolding($locked->refresh()->load(['asset', 'lots'])),
                'sale_summary' => [
                    'quantity_sold' => $sellQty->__toString(),
                    'net_proceeds' => $netProceeds->__toString(),
                    'cost_basis_relieved' => $costBasisRelieved->__toString(),
                    'realized_gain_loss' => $realizedGainLoss->__toString(),
                ],
            ];
        });
    }

    public function updatePrice(User $user, InvestmentHolding $holding, string $unitPrice, string $priceDate): InvestmentHolding
    {
        return DB::transaction(function () use ($user, $holding, $unitPrice, $priceDate): InvestmentHolding {
            $price = BigDecimal::of($unitPrice)->toScale(8, RoundingMode::HalfUp);
            $marketVal = BigDecimal::of($holding->total_quantity)->multipliedBy($price)->toScale(4, RoundingMode::HalfUp);

            $holding->update([
                'latest_unit_price' => $price->__toString(),
                'price_updated_at' => now(),
            ]);

            $this->valuationService->recordValuation(
                $user,
                $holding->asset,
                $priceDate,
                $marketVal->__toString(),
                sprintf('Market quote @ %s', $price->strippedOfTrailingZeros()->__toString()),
                ValuationMethod::MARKET_QUOTE,
            );

            return $holding->refresh()->load(['asset', 'lots']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function recordIncome(User $user, InvestmentHolding $holding, array $data): array
    {
        return DB::transaction(function () use ($user, $holding, $data): array {
            /** @var FinancialAccount|null $acc */
            $acc = FinancialAccount::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->find((int) $data['financial_account_id']);
            if ($acc === null) {
                throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Deposit account not found.', 404);
            }

            $amount = BigDecimal::of((string) $data['amount'])->toScale(4, RoundingMode::HalfUp);
            $date = (string) ($data['income_date'] ?? Carbon::today()->toDateString());
            $incomeLedger = LedgerAccount::query()
                ->withoutTenantScope()
                ->firstOrCreate(
                    ['user_id' => $user->id, 'code' => 'SYS-IN-INV-DIV'],
                    [
                        'name' => 'Investment Dividend & Coupon Income',
                        'account_type' => LedgerAccountType::INCOME,
                        'normal_balance' => NormalBalance::CREDIT,
                        'currency_code' => $acc->currency_code,
                        'system_key' => null,
                        'is_system' => true,
                        'is_active' => true,
                    ],
                );

            $tx = $this->transactionPostingService->postCustomJournalTransaction($user, new CustomDomainTransactionDto(
                transactionType: TransactionType::INCOME,
                financialAccountId: $acc->id,
                transactionDate: $date,
                amount: $amount->__toString(),
                description: sprintf('Dividend / Yield: %s', $holding->ticker_symbol ?? $holding->asset->name),
                journalDraft: new JournalPostingDraft(
                    entryDate: $date,
                    description: sprintf('Dividend / Yield: %s', $holding->ticker_symbol ?? $holding->asset->name),
                    sourceType: 'investment_holdings',
                    sourceId: $holding->id,
                    lines: [
                        new JournalLineDraft(
                            ledgerAccountId: $acc->ledger_account_id,
                            direction: NormalBalance::DEBIT,
                            nativeAmount: $amount->__toString(),
                            currencyCode: $acc->currency_code,
                            memo: 'Dividend / coupon cash received',
                        ),
                        new JournalLineDraft(
                            ledgerAccountId: $incomeLedger->id,
                            direction: NormalBalance::CREDIT,
                            nativeAmount: $amount->__toString(),
                            currencyCode: $acc->currency_code,
                            memo: 'Investment income',
                        ),
                    ],
                ),
                sourceModule: 'investment_holdings',
                sourceRecordId: $holding->id,
            ));

            return [
                'holding_id' => $holding->id,
                'transaction_id' => $tx->id,
                'amount' => $amount->__toString(),
                'income_date' => $date,
            ];
        });
    }

    /** @return array<string, mixed> */
    public function serializeHolding(InvestmentHolding $h): array
    {
        $qty = BigDecimal::of($h->total_quantity)->toScale(10, RoundingMode::HalfUp);
        $avg = BigDecimal::of($h->average_unit_cost)->toScale(8, RoundingMode::HalfUp);
        $price = BigDecimal::of($h->latest_unit_price)->toScale(8, RoundingMode::HalfUp);
        $costBasis = $qty->multipliedBy($avg)->toScale(4, RoundingMode::HalfUp);
        $marketValue = $qty->multipliedBy($price)->toScale(4, RoundingMode::HalfUp);
        $unrealized = $marketValue->minus($costBasis)->toScale(4, RoundingMode::HalfUp);
        $returnPct = $costBasis->isPositive()
            ? $unrealized->dividedBy($costBasis, 6, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp)->__toString()
            : '0.00';

        return [
            'id' => $h->id,
            'asset_id' => $h->asset_id,
            'name' => $h->asset->name,
            'asset_type' => $h->asset->asset_type->value,
            'currency_code' => $h->asset->currency_code,
            'ticker_symbol' => $h->ticker_symbol,
            'exchange_name' => $h->exchange_name,
            'cost_basis_method' => $h->cost_basis_method->value,
            'total_quantity' => $h->total_quantity,
            'average_unit_cost' => $h->average_unit_cost,
            'latest_unit_price' => $h->latest_unit_price,
            'cost_basis' => $costBasis->__toString(),
            'market_value' => $marketValue->__toString(),
            'unrealized_gain_loss' => $unrealized->__toString(),
            'unrealized_return_percent' => $returnPct,
            'lots' => $h->lots->map(static fn (InvestmentLot $l): array => [
                'id' => $l->id,
                'lot_date' => $l->lot_date->toDateString(),
                'quantity' => $l->quantity,
                'remaining_quantity' => $l->remaining_quantity,
                'unit_cost' => $l->unit_cost,
                'fees_amount' => $l->fees_amount,
            ])->values()->all(),
        ];
    }
}
