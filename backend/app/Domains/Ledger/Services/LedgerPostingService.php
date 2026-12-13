<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\JournalEntryStatus;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Events\JournalEntryPosted;
use App\Domains\Ledger\Exceptions\UnbalancedJournalException;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Models\JournalLine;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Reference\Models\Currency;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Money\InvalidMonetaryAmountException;
use App\Shared\Money\MoneyMathService;
use App\Shared\Money\MoneyValue;
use App\Shared\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class LedgerPostingService
{
    public function __construct(
        private readonly MoneyMathService $moneyMath,
        private readonly ExchangeRateResolverService $fxResolver,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function post(User $user, JournalPostingDraft $draft): JournalEntry
    {
        if (count($draft->lines) < 2) {
            throw new FinoraDomainException(
                ErrorCode::LEDGER_UNBALANCED_ENTRY,
                'A journal entry must contain at least 2 balanced lines.',
                422,
            );
        }

        return DB::transaction(function () use ($user, $draft): JournalEntry {
            $accountIds = array_values(array_unique(array_map(
                static fn ($line): int => $line->ledgerAccountId,
                $draft->lines,
            )));
            sort($accountIds);

            // Deadlock-safe ascending row lock on all involved ledger accounts
            $accounts = LedgerAccount::query()
                ->withoutTenantScope()
                ->whereIn('id', $accountIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($accountIds as $accountId) {
                /** @var LedgerAccount|null $account */
                $account = $accounts->get($accountId);

                if ($account === null || $account->user_id !== $user->id) {
                    throw new AuthorizationException('One or more ledger accounts do not belong to the authenticated user.');
                }

                if (! $account->is_active) {
                    throw new FinoraDomainException(
                        ErrorCode::ACCOUNT_ARCHIVED,
                        sprintf('Ledger account "%s" is inactive and cannot accept postings.', $account->name),
                        422,
                    );
                }
            }

            $baseCurrencyRaw = $user->financialProfile()->value('base_currency_code');
            $baseCurrencyCode = is_string($baseCurrencyRaw) && strlen($baseCurrencyRaw) === 3 ? $baseCurrencyRaw : 'USD';

            /** @var array<string, int> $currencyScales */
            $currencyScales = Currency::query()
                ->pluck('decimal_digits', 'code')
                ->map(static fn ($d): int => (int) $d)
                ->all();

            $baseScale = $currencyScales[$baseCurrencyCode] ?? 2;

            $preparedLines = [];
            $totalDebitBase = BigDecimal::zero();
            $totalCreditBase = BigDecimal::zero();
            $totalDebitNative = BigDecimal::zero();
            $totalCreditNative = BigDecimal::zero();
            $distinctCurrencies = [];

            foreach ($draft->lines as $idx => $lineDraft) {
                $lineCurrency = strtoupper(trim($lineDraft->currencyCode));
                $lineScale = $currencyScales[$lineCurrency] ?? 2;
                $distinctCurrencies[$lineCurrency] = true;

                $nativeNormalized = MoneyMathService::normalizeDecimal($lineDraft->nativeAmount, 4);
                $nativeDec = BigDecimal::of($nativeNormalized);

                if (! $nativeDec->isPositive()) {
                    throw new InvalidMonetaryAmountException('Every journal line amount must be strictly greater than zero.');
                }

                $fxResult = $this->fxResolver->resolve(
                    $user->id,
                    $lineCurrency,
                    $baseCurrencyCode,
                    $draft->entryDate,
                    $lineDraft->fxRateOverride,
                );

                if ($lineDraft->baseAmountOverride !== null) {
                    $baseNormalized = MoneyMathService::normalizeDecimal($lineDraft->baseAmountOverride, 4);
                } else {
                    $sourceMoney = new MoneyValue($nativeNormalized, $lineCurrency, $lineScale);
                    $converted = $this->moneyMath->convert($sourceMoney, $baseCurrencyCode, $baseScale, $fxResult->rate);
                    $baseNormalized = $converted->amount;
                }

                $baseDec = BigDecimal::of($baseNormalized);

                if ($lineDraft->direction === NormalBalance::DEBIT) {
                    $debitNative = $nativeNormalized;
                    $creditNative = '0.0000';
                    $debitBase = $baseNormalized;
                    $creditBase = '0.0000';
                    $totalDebitNative = $totalDebitNative->plus($nativeDec);
                    $totalDebitBase = $totalDebitBase->plus($baseDec);
                } else {
                    $debitNative = '0.0000';
                    $creditNative = $nativeNormalized;
                    $debitBase = '0.0000';
                    $creditBase = $baseNormalized;
                    $totalCreditNative = $totalCreditNative->plus($nativeDec);
                    $totalCreditBase = $totalCreditBase->plus($baseDec);
                }

                $preparedLines[] = [
                    'user_id' => $user->id,
                    'ledger_account_id' => $lineDraft->ledgerAccountId,
                    'line_order' => $idx + 1,
                    'currency_code' => $lineCurrency,
                    'debit_native_amount' => $debitNative,
                    'credit_native_amount' => $creditNative,
                    'fx_rate_to_base' => $fxResult->rate,
                    'debit_base_amount' => $debitBase,
                    'credit_base_amount' => $creditBase,
                    'memo' => $lineDraft->memo,
                ];
            }

            // Mandatory Zero-Sum Law in base currency
            if ($totalDebitBase->compareTo($totalCreditBase) !== 0) {
                throw new UnbalancedJournalException(
                    (string) $totalDebitBase->toScale(4, RoundingMode::HalfUp),
                    (string) $totalCreditBase->toScale(4, RoundingMode::HalfUp),
                    $baseCurrencyCode,
                );
            }

            // If single-currency entry, native totals must also balance identically
            if (count($distinctCurrencies) === 1 && $totalDebitNative->compareTo($totalCreditNative) !== 0) {
                $onlyCurrency = (string) array_key_first($distinctCurrencies);
                throw new UnbalancedJournalException(
                    (string) $totalDebitNative->toScale(4, RoundingMode::HalfUp),
                    (string) $totalCreditNative->toScale(4, RoundingMode::HalfUp),
                    $onlyCurrency,
                );
            }

            $entryNumber = $this->generateEntryNumber($user->id, $draft->entryDate);
            $now = now();

            $entry = JournalEntry::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'entry_number' => $entryNumber,
                'entry_date' => $draft->entryDate,
                'description' => mb_substr(trim($draft->description), 0, 255),
                'source_type' => mb_substr(trim($draft->sourceType), 0, 64),
                'source_id' => $draft->sourceId,
                'status' => JournalEntryStatus::POSTED,
                'reversal_of_entry_id' => $draft->reversalOfEntryId,
                'reversed_by_entry_id' => null,
                'posted_at' => $now,
                'created_at' => $now,
            ]);

            foreach ($preparedLines as $lineData) {
                JournalLine::query()->withoutTenantScope()->create(array_merge($lineData, [
                    'journal_entry_id' => $entry->id,
                    'created_at' => $now,
                ]));
            }

            $entry->load('lines');

            $this->auditLogger->record(
                eventType: 'ledger.journal.posted',
                userId: $user->id,
                auditableType: 'journal_entry',
                auditableId: $entry->id,
                metadata: [
                    'entry_number' => $entry->entry_number,
                    'source_type' => $entry->source_type,
                    'total_base' => (string) $totalDebitBase->toScale(4, RoundingMode::HalfUp),
                    'line_count' => count($preparedLines),
                ],
            );

            event(new JournalEntryPosted($entry));

            return $entry;
        });
    }

    private function generateEntryNumber(int $userId, string $entryDate): string
    {
        $ym = substr(str_replace('-', '', $entryDate), 0, 6);
        $prefix = sprintf('JE-%s-', $ym);

        $latest = JournalEntry::query()
            ->withoutTenantScope()
            ->where('user_id', $userId)
            ->where('entry_number', 'like', $prefix.'%')
            ->orderByDesc('entry_number')
            ->lockForUpdate()
            ->value('entry_number');

        $seq = 1;
        if (is_string($latest) && strlen($latest) > strlen($prefix)) {
            $seq = ((int) substr($latest, strlen($prefix))) + 1;
        }

        return sprintf('%s%06d', $prefix, $seq);
    }
}
