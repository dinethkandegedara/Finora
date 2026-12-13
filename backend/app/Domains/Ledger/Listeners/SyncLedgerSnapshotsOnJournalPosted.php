<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Listeners;

use App\Domains\Ledger\Events\JournalEntryPosted;
use App\Domains\Ledger\Services\LedgerSnapshotService;

class SyncLedgerSnapshotsOnJournalPosted
{
    public function __construct(
        private readonly LedgerSnapshotService $snapshotService,
    ) {}

    public function handle(JournalEntryPosted $event): void
    {
        $this->snapshotService->syncFromEntry($event->entry);
    }
}
