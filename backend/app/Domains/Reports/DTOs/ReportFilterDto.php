<?php

declare(strict_types=1);

namespace App\Domains\Reports\DTOs;

use App\Domains\Reports\Enums\DateRangePreset;
use Carbon\CarbonImmutable;

final readonly class ReportFilterDto
{
    /**
     * @param  list<int>  $accountIds
     * @param  list<int>  $categoryIds
     * @param  list<int>  $tagIds
     * @param  list<int>  $activityIds
     */
    public function __construct(
        public CarbonImmutable $dateFrom,
        public CarbonImmutable $dateTo,
        public DateRangePreset $preset,
        public string $currencyCode,
        public array $accountIds = [],
        public array $categoryIds = [],
        public array $tagIds = [],
        public array $activityIds = [],
        public bool $includeTransfers = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toMetaArray(): array
    {
        return [
            'date_from' => $this->dateFrom->format('Y-m-d'),
            'date_to' => $this->dateTo->format('Y-m-d'),
            'preset' => $this->preset->value,
            'currency_code' => $this->currencyCode,
            'account_ids' => $this->accountIds,
            'category_ids' => $this->categoryIds,
            'tag_ids' => $this->tagIds,
            'activity_ids' => $this->activityIds,
            'include_transfers' => $this->includeTransfers,
        ];
    }
}
