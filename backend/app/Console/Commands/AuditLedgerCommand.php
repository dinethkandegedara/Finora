<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Ledger\Models\JournalEntry;
use Brick\Math\BigDecimal;
use Illuminate\Console\Command;

class AuditLedgerCommand extends Command
{
    protected $signature = 'finora:audit-ledger';

    protected $description = 'Verify double-entry zero-sum balance across every posted journal entry.';

    public function handle(): int
    {
        $checked = 0;
        $violations = 0;

        JournalEntry::query()
            ->withoutTenantScope()
            ->with('lines')
            ->chunkById(200, function ($entries) use (&$checked, &$violations): void {
                foreach ($entries as $entry) {
                    $checked++;
                    $debits = BigDecimal::zero();
                    $credits = BigDecimal::zero();

                    foreach ($entry->lines as $line) {
                        $debits = $debits->plus(BigDecimal::of((string) $line->debit_base_amount));
                        $credits = $credits->plus(BigDecimal::of((string) $line->credit_base_amount));
                    }

                    if (! $debits->isEqualTo($credits)) {
                        $violations++;
                        $this->error("Imbalanced journal entry #{$entry->id}: debits={$debits} credits={$credits}");
                    }
                }
            });

        if ($violations > 0) {
            $this->error("Ledger audit FAILED: {$violations} imbalanced journal entries out of {$checked} checked.");

            return self::FAILURE;
        }

        $this->info("Ledger audit PASSED: {$checked} journal entries verified with zero imbalances.");

        return self::SUCCESS;
    }
}
