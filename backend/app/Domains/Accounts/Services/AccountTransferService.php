<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Services;

use App\Domains\Accounts\DTOs\TransferDto;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Services\ExchangeRateResolverService;
use App\Domains\Ledger\Services\LedgerPostingService;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Reference\Models\Currency;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Money\MoneyMathService;
use App\Shared\Money\MoneyValue;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class AccountTransferService
{
    public function __construct(
        private readonly LedgerPostingService $postingService,
        private readonly SystemLedgerProvisioner $ledgerProvisioner,
        private readonly ExchangeRateResolverService $fxResolver,
        private readonly MoneyMathService $moneyMath,
    ) {}

    /**
     * @return array{journal_entry: JournalEntry, from_account: FinancialAccount, to_account: FinancialAccount}
     */
    public function transfer(User $user, TransferDto $dto): array
    {
        if ($dto->fromAccountId === $dto->toAccountId) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Source and destination accounts must be different.',
                422,
                ['to_account_id' => ['Cannot transfer to the same account.']],
            );
        }

        $sourceAmount = MoneyMathService::normalizeDecimal($dto->sourceAmount, 4);
        if (BigDecimal::of($sourceAmount)->compareTo(BigDecimal::zero()) <= 0) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Transfer amount must be greater than zero.',
                422,
                ['source_amount' => ['Amount must be strictly positive.']],
            );
        }

        $feeAmount = $dto->feeAmount !== null && trim($dto->feeAmount) !== ''
            ? MoneyMathService::normalizeDecimal($dto->feeAmount, 4)
            : '0.0000';

        if (BigDecimal::of($feeAmount)->compareTo(BigDecimal::zero()) < 0) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Transfer fee cannot be negative.',
                422,
                ['fee_amount' => ['Fee amount must be zero or positive.']],
            );
        }

        return DB::transaction(function () use ($user, $dto, $sourceAmount, $feeAmount): array {
            $ids = [$dto->fromAccountId, $dto->toAccountId];
            sort($ids, SORT_NUMERIC);

            $locked = FinancialAccount::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var FinancialAccount|null $fromAccount */
            $fromAccount = $locked->get($dto->fromAccountId);
            /** @var FinancialAccount|null $toAccount */
            $toAccount = $locked->get($dto->toAccountId);

            if ($fromAccount === null || $toAccount === null) {
                throw new FinoraDomainException(
                    ErrorCode::NOT_FOUND,
                    'One or both financial accounts could not be found.',
                    404,
                );
            }

            if ($fromAccount->is_archived || $toAccount->is_archived) {
                throw new FinoraDomainException(
                    ErrorCode::ACCOUNT_ARCHIVED,
                    'Cannot transfer to or from an archived account.',
                    422,
                    ['accounts' => ['Archived accounts cannot participate in transfers.']],
                );
            }

            $baseCurrencyRaw = $user->financialProfile()->value('base_currency_code');
            $baseCurrencyCode = is_string($baseCurrencyRaw) && strlen($baseCurrencyRaw) === 3 ? $baseCurrencyRaw : 'USD';

            $currencyScales = Currency::query()
                ->whereIn('code', array_values(array_unique([$fromAccount->currency_code, $toAccount->currency_code, $baseCurrencyCode])))
                ->pluck('decimal_digits', 'code');

            $fromScale = (int) ($currencyScales->get($fromAccount->currency_code) ?? 2);
            $toScale = (int) ($currencyScales->get($toAccount->currency_code) ?? 2);
            $baseScale = (int) ($currencyScales->get($baseCurrencyCode) ?? 2);

            $lines = [];
            $sameCurrency = $fromAccount->currency_code === $toAccount->currency_code;

            if ($sameCurrency) {
                if ($dto->destinationAmount !== null && trim($dto->destinationAmount) !== '') {
                    $normalizedDest = MoneyMathService::normalizeDecimal($dto->destinationAmount, 4);
                    if (BigDecimal::of($normalizedDest)->compareTo(BigDecimal::of($sourceAmount)) !== 0) {
                        throw new FinoraDomainException(
                            ErrorCode::VALIDATION_FAILED,
                            'Destination amount must match source amount for same-currency transfers.',
                            422,
                            ['destination_amount' => ['Destination amount must equal source amount for same-currency transfers.']],
                        );
                    }
                }

                $sourceToBaseFx = $this->fxResolver->resolve($user->id, $fromAccount->currency_code, $baseCurrencyCode, $dto->entryDate);
                $baseAmount = $this->moneyMath->convert(
                    new MoneyValue($sourceAmount, $fromAccount->currency_code, $fromScale),
                    $baseCurrencyCode,
                    $baseScale,
                    $sourceToBaseFx->rate,
                )->amount;

                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $fromAccount->ledger_account_id,
                    direction: NormalBalance::CREDIT,
                    nativeAmount: $sourceAmount,
                    currencyCode: $fromAccount->currency_code,
                    fxRateOverride: $sourceToBaseFx->rate,
                    memo: $dto->memo ?? sprintf('Transfer to %s', $toAccount->name),
                    baseAmountOverride: $baseAmount,
                );

                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $toAccount->ledger_account_id,
                    direction: NormalBalance::DEBIT,
                    nativeAmount: $sourceAmount,
                    currencyCode: $toAccount->currency_code,
                    fxRateOverride: $sourceToBaseFx->rate,
                    memo: $dto->memo ?? sprintf('Transfer from %s', $fromAccount->name),
                    baseAmountOverride: $baseAmount,
                );

                $feeFxRate = $sourceToBaseFx->rate;
            } else {
                // Cross-currency transfer
                if ($dto->destinationAmount !== null && trim($dto->destinationAmount) !== '') {
                    $destinationAmount = MoneyMathService::normalizeDecimal($dto->destinationAmount, 4);
                    if (BigDecimal::of($destinationAmount)->compareTo(BigDecimal::zero()) <= 0) {
                        throw new FinoraDomainException(
                            ErrorCode::VALIDATION_FAILED,
                            'Destination amount must be strictly positive.',
                            422,
                            ['destination_amount' => ['Destination amount must be greater than zero.']],
                        );
                    }
                } elseif ($dto->fxRate !== null && trim($dto->fxRate) !== '') {
                    $pairRate = MoneyMathService::normalizeDecimal($dto->fxRate, 10);
                    if (BigDecimal::of($pairRate)->compareTo(BigDecimal::zero()) <= 0) {
                        throw new FinoraDomainException(
                            ErrorCode::VALIDATION_FAILED,
                            'Exchange rate must be strictly positive.',
                            422,
                            ['fx_rate' => ['Exchange rate must be greater than zero.']],
                        );
                    }
                    $destinationAmount = $this->moneyMath->convert(
                        new MoneyValue($sourceAmount, $fromAccount->currency_code, $fromScale),
                        $toAccount->currency_code,
                        $toScale,
                        $pairRate,
                    )->amount;
                } else {
                    $pairFx = $this->fxResolver->resolve($user->id, $fromAccount->currency_code, $toAccount->currency_code, $dto->entryDate);
                    $destinationAmount = $this->moneyMath->convert(
                        new MoneyValue($sourceAmount, $fromAccount->currency_code, $fromScale),
                        $toAccount->currency_code,
                        $toScale,
                        $pairFx->rate,
                    )->amount;
                }

                if ($fromAccount->currency_code === $baseCurrencyCode) {
                    $sourceBase = $sourceAmount;
                    $sourceFxRate = '1.0000000000';
                    $destBase = $sourceAmount;
                    $destFxRate = (string) BigDecimal::of($destBase)
                        ->dividedBy(BigDecimal::of($destinationAmount), 10, RoundingMode::HalfUp);
                    $fxDelta = BigDecimal::zero();
                } elseif ($toAccount->currency_code === $baseCurrencyCode) {
                    $destBase = $destinationAmount;
                    $destFxRate = '1.0000000000';
                    $sourceBase = $destinationAmount;
                    $sourceFxRate = (string) BigDecimal::of($sourceBase)
                        ->dividedBy(BigDecimal::of($sourceAmount), 10, RoundingMode::HalfUp);
                    $fxDelta = BigDecimal::zero();
                } else {
                    $sourceToBaseFx = $this->fxResolver->resolve($user->id, $fromAccount->currency_code, $baseCurrencyCode, $dto->entryDate);
                    $destToBaseFx = $this->fxResolver->resolve($user->id, $toAccount->currency_code, $baseCurrencyCode, $dto->entryDate);

                    $sourceFxRate = $sourceToBaseFx->rate;
                    $destFxRate = $destToBaseFx->rate;

                    $sourceBase = $this->moneyMath->convert(
                        new MoneyValue($sourceAmount, $fromAccount->currency_code, $fromScale),
                        $baseCurrencyCode,
                        $baseScale,
                        $sourceFxRate,
                    )->amount;

                    $destBase = $this->moneyMath->convert(
                        new MoneyValue($destinationAmount, $toAccount->currency_code, $toScale),
                        $baseCurrencyCode,
                        $baseScale,
                        $destFxRate,
                    )->amount;

                    $fxDelta = BigDecimal::of($destBase)->minus(BigDecimal::of($sourceBase))->toScale(4, RoundingMode::HalfUp);
                }

                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $fromAccount->ledger_account_id,
                    direction: NormalBalance::CREDIT,
                    nativeAmount: $sourceAmount,
                    currencyCode: $fromAccount->currency_code,
                    fxRateOverride: $sourceFxRate,
                    memo: $dto->memo ?? sprintf('Transfer to %s', $toAccount->name),
                    baseAmountOverride: $sourceBase,
                );

                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $toAccount->ledger_account_id,
                    direction: NormalBalance::DEBIT,
                    nativeAmount: $destinationAmount,
                    currencyCode: $toAccount->currency_code,
                    fxRateOverride: $destFxRate,
                    memo: $dto->memo ?? sprintf('Transfer from %s', $fromAccount->name),
                    baseAmountOverride: $destBase,
                );

                if (! $fxDelta->isZero()) {
                    $fxVarianceAccount = $this->ledgerProvisioner->getSystemAccount($user, SystemLedgerKey::FX_REALIZED_VARIANCE);
                    $absDelta = (string) $fxDelta->abs()->toScale(4, RoundingMode::HalfUp);

                    $lines[] = new JournalLineDraft(
                        ledgerAccountId: $fxVarianceAccount->id,
                        direction: $fxDelta->isPositive() ? NormalBalance::CREDIT : NormalBalance::DEBIT,
                        nativeAmount: $absDelta,
                        currencyCode: $baseCurrencyCode,
                        fxRateOverride: '1.0000000000',
                        memo: 'Cross-currency transfer FX rounding variance',
                        baseAmountOverride: $absDelta,
                    );
                }

                $feeFxRate = $sourceFxRate;
            }

            if (BigDecimal::of($feeAmount)->compareTo(BigDecimal::zero()) > 0) {
                $feeExpenseAccount = $this->ledgerProvisioner->getSystemAccount($user, SystemLedgerKey::TRANSFER_FEE_EXPENSE);
                $feeBase = $this->moneyMath->convert(
                    new MoneyValue($feeAmount, $fromAccount->currency_code, $fromScale),
                    $baseCurrencyCode,
                    $baseScale,
                    $feeFxRate,
                )->amount;

                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $fromAccount->ledger_account_id,
                    direction: NormalBalance::CREDIT,
                    nativeAmount: $feeAmount,
                    currencyCode: $fromAccount->currency_code,
                    fxRateOverride: $feeFxRate,
                    memo: 'Transfer fee',
                    baseAmountOverride: $feeBase,
                );

                $lines[] = new JournalLineDraft(
                    ledgerAccountId: $feeExpenseAccount->id,
                    direction: NormalBalance::DEBIT,
                    nativeAmount: $feeAmount,
                    currencyCode: $fromAccount->currency_code,
                    fxRateOverride: $feeFxRate,
                    memo: sprintf('Transfer fee (%s -> %s)', $fromAccount->name, $toAccount->name),
                    baseAmountOverride: $feeBase,
                );
            }

            $description = $dto->description !== null && trim($dto->description) !== ''
                ? trim($dto->description)
                : sprintf('Transfer: %s -> %s', $fromAccount->name, $toAccount->name);

            $journalEntry = $this->postingService->post(
                $user,
                new JournalPostingDraft(
                    entryDate: $dto->entryDate,
                    description: $description,
                    sourceType: 'account_transfer',
                    sourceId: null,
                    lines: $lines,
                ),
            );

            return [
                'journal_entry' => $journalEntry->load('lines.ledgerAccount'),
                'from_account' => $fromAccount->refresh()->load('ledgerAccount'),
                'to_account' => $toAccount->refresh()->load('ledgerAccount'),
            ];
        });
    }
}
