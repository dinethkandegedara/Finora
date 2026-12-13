<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\JournalEntryStatus;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Exceptions\JournalAlreadyReversedException;
use App\Domains\Ledger\Models\JournalEntry;
use App\Shared\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class LedgerReversalService
{
    public function __construct(
        private readonly LedgerPostingService $postingService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function reverse(
        User $user,
        JournalEntry $entry,
        string $reason,
        ?string $reversalDate = null,
    ): JournalEntry {
        if ($entry->user_id !== $user->id) {
            throw new AuthorizationException('You are not authorized to reverse this journal entry.');
        }

        return DB::transaction(function () use ($user, $entry, $reason, $reversalDate): JournalEntry {
            /** @var JournalEntry $locked */
            $locked = JournalEntry::query()
                ->withoutTenantScope()
                ->with('lines')
                ->whereKey($entry->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === JournalEntryStatus::REVERSED) {
                throw new JournalAlreadyReversedException($locked->entry_number);
            }

            $mirrorLines = [];
            foreach ($locked->lines as $line) {
                $isDebit = BigDecimal::of($line->debit_native_amount)->isPositive();

                $mirrorLines[] = new JournalLineDraft(
                    ledgerAccountId: $line->ledger_account_id,
                    direction: $isDebit ? NormalBalance::CREDIT : NormalBalance::DEBIT,
                    nativeAmount: $isDebit ? $line->debit_native_amount : $line->credit_native_amount,
                    currencyCode: $line->currency_code,
                    fxRateOverride: $line->fx_rate_to_base,
                    memo: sprintf('Reversal of %s: %s', $locked->entry_number, trim($reason)),
                    baseAmountOverride: $isDebit ? $line->debit_base_amount : $line->credit_base_amount,
                );
            }

            $reversal = $this->postingService->post(
                $user,
                new JournalPostingDraft(
                    entryDate: $reversalDate ?? $locked->entry_date,
                    description: sprintf('Reversal of %s (%s)', $locked->entry_number, trim($reason)),
                    sourceType: 'reversal',
                    sourceId: $locked->id,
                    lines: $mirrorLines,
                    reversalOfEntryId: $locked->id,
                ),
            );

            $locked->forceFill([
                'status' => JournalEntryStatus::REVERSED,
                'reversed_by_entry_id' => $reversal->id,
            ])->save();

            $this->auditLogger->record(
                eventType: 'ledger.journal.reversed',
                userId: $user->id,
                auditableType: 'journal_entry',
                auditableId: $locked->id,
                metadata: [
                    'original_entry_number' => $locked->entry_number,
                    'reversal_entry_number' => $reversal->entry_number,
                    'reason' => trim($reason),
                ],
            );

            return $reversal;
        });
    }

    /**
     * @return array{reversal: JournalEntry, replacement: JournalEntry}
     */
    public function reverseAndReplace(
        User $user,
        JournalEntry $original,
        JournalPostingDraft $replacementDraft,
        string $reason,
        ?string $reversalDate = null,
    ): array {
        return DB::transaction(function () use ($user, $original, $replacementDraft, $reason, $reversalDate): array {
            $reversal = $this->reverse($user, $original, $reason, $reversalDate);
            $replacement = $this->postingService->post($user, $replacementDraft);

            return [
                'reversal' => $reversal,
                'replacement' => $replacement,
            ];
        });
    }
}
