<?php

declare(strict_types=1);

namespace App\Domains\Calendar\DTOs;

final readonly class CalendarEventDto
{
    public function __construct(
        public string $eventKey,
        public string $sourceType,
        public int $sourceId,
        public string $title,
        public string $dueDate,
        public string $direction,
        public string $expectedAmount,
        public string $currencyCode,
        public string $baseExpectedAmount,
        public string $status,
        public string $actionUrl,
        public ?string $actualAmount = null,
        public ?string $actualDate = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'event_key' => $this->eventKey,
            'source_type' => $this->sourceType,
            'source_id' => $this->sourceId,
            'title' => $this->title,
            'due_date' => $this->dueDate,
            'direction' => $this->direction,
            'expected_amount' => $this->expectedAmount,
            'currency_code' => $this->currencyCode,
            'base_expected_amount' => $this->baseExpectedAmount,
            'status' => $this->status,
            'action_url' => $this->actionUrl,
            'actual_amount' => $this->actualAmount,
            'actual_date' => $this->actualDate,
        ];
    }
}
