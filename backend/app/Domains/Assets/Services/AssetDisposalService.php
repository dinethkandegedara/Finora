<?php

declare(strict_types=1);

namespace App\Domains\Assets\Services;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Assets\Enums\AssetStatus;
use App\Domains\Assets\Enums\PledgeStatus;
use App\Domains\Assets\Models\Asset;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Services\LedgerPostingService;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Transactions\DTOs\CustomDomainTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\TransactionPostingService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class AssetDisposalService
{
    public function __construct(
        private readonly LedgerPostingService $ledgerPostingService,
        private readonly SystemLedgerProvisioner $systemLedgerProvisioner,
        private readonly TransactionPostingService $transactionPostingService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function dispose(User $user, Asset $asset, array $data): array
    {
        return DB::transaction(function () use ($user, $asset, $data): array {
            /** @var Asset $locked */
            $locked = Asset::query()->withoutTenantScope()->lockForUpdate()->findOrFail($asset->id);

            if ($locked->status === AssetStatus::DISPOSED) {
                throw new FinoraDomainException(ErrorCode::HISTORICAL_OCCURRENCE_IMMUTABLE, 'Asset is already disposed.', 409);
            }
            if ($locked->pledge_status === PledgeStatus::PLEDGED) {
                throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Cannot dispose a pledged asset. Redeem the gold pawn pledge first.', 422);
            }

            $salePrice = BigDecimal::of((string) ($data['sale_price'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
            $sellingCosts = BigDecimal::of((string) ($data['selling_costs'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
            $netProceeds = $salePrice->minus($sellingCosts)->toScale(4, RoundingMode::HalfUp);
            if ($netProceeds->isNegative()) {
                throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Net proceeds cannot be negative.', 422);
            }

            $carryingCost = BigDecimal::of($locked->acquisition_cost)
                ->multipliedBy($locked->ownership_percentage)
                ->dividedBy('100', 4, RoundingMode::HalfUp);
            $realizedGainLoss = $netProceeds->minus($carryingCost)->toScale(4, RoundingMode::HalfUp);
            $disposalDate = (string) $data['disposal_date'];

            $lines = [];
            /** @var FinancialAccount|null $recAcc */
            $recAcc = null;
            if ($netProceeds->isPositive()) {
                $recAcc = FinancialAccount::query()
                    ->withoutTenantScope()
                    ->where('user_id', $user->id)
                    ->find((int) ($data['receiving_account_id'] ?? 0));
                if ($recAcc === null) {
                    throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'receiving_account_id is required when net proceeds > 0.', 422);
                }
                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $recAcc->ledger_account_id,
                    direction: NormalBalance::DEBIT,
                    nativeAmount: $netProceeds->__toString(),
                    currencyCode: $recAcc->currency_code,
                    memo: 'Net proceeds from asset disposal',
                );
            }

            if ($carryingCost->isPositive()) {
                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $locked->ledger_account_id,
                    direction: NormalBalance::CREDIT,
                    nativeAmount: $carryingCost->__toString(),
                    currencyCode: $locked->currency_code,
                    memo: 'Asset carrying cost derecognized',
                );
            }

            if ($realizedGainLoss->isPositive()) {
                $gainAcct = $this->systemLedgerProvisioner->getSystemAccount($user, SystemLedgerKey::REALIZED_CAPITAL_GAIN);
                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $gainAcct->id,
                    direction: NormalBalance::CREDIT,
                    nativeAmount: $realizedGainLoss->__toString(),
                    currencyCode: $locked->currency_code,
                    memo: 'Realized capital gain on asset disposal',
                );
            } elseif ($realizedGainLoss->isNegative()) {
                $lossAcct = $this->systemLedgerProvisioner->getSystemAccount($user, SystemLedgerKey::REALIZED_CAPITAL_LOSS);
                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $lossAcct->id,
                    direction: NormalBalance::DEBIT,
                    nativeAmount: $realizedGainLoss->abs()->__toString(),
                    currencyCode: $locked->currency_code,
                    memo: 'Realized capital loss on asset disposal',
                );
            }

            if ($lines !== []) {
                $draft = new JournalPostingDraft(
                    entryDate: $disposalDate,
                    description: 'Asset disposal: '.$locked->name,
                    sourceType: 'assets',
                    sourceId: $locked->id,
                    lines: $lines,
                );

                if ($recAcc !== null && $netProceeds->isPositive()) {
                    $this->transactionPostingService->postCustomJournalTransaction($user, new CustomDomainTransactionDto(
                        transactionType: TransactionType::ASSET_DISPOSAL,
                        financialAccountId: $recAcc->id,
                        transactionDate: $disposalDate,
                        amount: $netProceeds->__toString(),
                        description: 'Asset disposal: '.$locked->name,
                        journalDraft: $draft,
                        sourceModule: 'assets',
                        sourceRecordId: $locked->id,
                        notes: isset($data['notes']) ? (string) $data['notes'] : null,
                    ));
                } else {
                    $this->ledgerPostingService->post($user, $draft);
                }
            }

            $locked->update([
                'status' => AssetStatus::DISPOSED,
                'disposed_at' => $disposalDate,
                'current_valuation' => '0.0000',
            ]);

            $this->auditLogger->record(
                eventType: 'asset.disposed',
                userId: $user->id,
                auditableType: Asset::class,
                auditableId: $locked->id,
                newValues: [
                    'disposal_date' => $disposalDate,
                    'net_proceeds' => $netProceeds->__toString(),
                    'carrying_cost' => $carryingCost->__toString(),
                    'realized_gain_loss' => $realizedGainLoss->__toString(),
                ],
            );

            return [
                'asset_id' => $locked->id,
                'status' => AssetStatus::DISPOSED->value,
                'disposal_date' => $disposalDate,
                'net_proceeds' => $netProceeds->__toString(),
                'carrying_cost' => $carryingCost->__toString(),
                'realized_gain_loss' => $realizedGainLoss->__toString(),
            ];
        });
    }

    /** @return array<string, mixed> */
    public function costOfOwnershipSummary(Asset $asset): array
    {
        $txs = Transaction::query()
            ->withoutTenantScope()
            ->where('user_id', $asset->user_id)
            ->where('source_module', 'assets')
            ->where('source_record_id', $asset->id)
            ->orderByDesc('transaction_date')
            ->get(['id', 'transaction_date', 'transaction_type', 'amount', 'description']);

        $totalCosts = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        foreach ($txs as $t) {
            if ($t->transaction_type === TransactionType::EXPENSE) {
                $totalCosts = $totalCosts->plus($t->amount)->toScale(4, RoundingMode::HalfUp);
            }
        }

        return [
            'asset_id' => $asset->id,
            'currency_code' => $asset->currency_code,
            'total_maintenance_and_insurance' => $totalCosts->__toString(),
            'transactions' => $txs->map(static fn (Transaction $t): array => [
                'id' => $t->id,
                'date' => $t->transaction_date->toDateString(),
                'type' => $t->transaction_type->value,
                'amount' => $t->amount,
                'description' => $t->description,
            ])->values()->all(),
        ];
    }
}
