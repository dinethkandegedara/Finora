<?php

declare(strict_types=1);

namespace App\Domains\Categories\DTOs;

final readonly class CategorizationMatchResult
{
    /**
     * @param  list<int>  $matchedRuleIds
     * @param  list<string>  $matchedRuleNames
     * @param  list<int>  $assignTagIds
     */
    public function __construct(
        public array $matchedRuleIds,
        public array $matchedRuleNames,
        public ?int $assignCategoryId,
        public array $assignTagIds,
    ) {}
}
