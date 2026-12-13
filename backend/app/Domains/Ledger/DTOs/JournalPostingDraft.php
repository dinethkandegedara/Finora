<?php

declare(strict_types=1);

namespace App\Domains\Ledger\DTOs;

final readonly class JournalPostingDraft
{
    /**
     * @param  list<JournalLineDraft>  $lines
     */
    public function __construct(
        public string $entryDate,
        public string $description,
        public string $sourceType,
        public ?int $sourceId,
        public array $lines,
        public ?int $reversalOfEntryId = null,
    ) {}
}
