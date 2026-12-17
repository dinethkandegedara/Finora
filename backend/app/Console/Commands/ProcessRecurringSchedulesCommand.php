<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Automation\Enums\AlertSeverity;
use App\Domains\Automation\Models\FinancialAlert;
use App\Domains\Calendar\Enums\OccurrenceStatus;
use App\Domains\Calendar\Models\ScheduleOccurrence;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class ProcessRecurringSchedulesCommand extends Command
{
    protected $signature = 'finora:process-recurring-schedules';

    protected $description = 'Process due recurring schedule occurrences into review-queue alerts.';

    public function handle(): int
    {
        $today = CarbonImmutable::today()->format('Y-m-d');
        $due = ScheduleOccurrence::query()
            ->withoutTenantScope()
            ->with('schedule')
            ->where('status', OccurrenceStatus::Upcoming->value)
            ->whereDate('due_date', '<=', $today)
            ->get();

        $queued = 0;
        foreach ($due as $occ) {
            $title = $occ->schedule?->title ?? 'Scheduled Payment';
            $alert = FinancialAlert::query()->withoutTenantScope()->firstOrCreate(
                [
                    'user_id' => $occ->user_id,
                    'dedup_key' => sprintf('recurring_due:%d:%s', $occ->id, $occ->due_date->format('Y-m-d')),
                ],
                [
                    'alert_type' => 'bill_due',
                    'severity' => AlertSeverity::Warning,
                    'title' => "Due Today: {$title}",
                    'body' => sprintf('Scheduled occurrence for "%s" is ready to confirm and post.', $title),
                    'entity_type' => 'schedule_occurrence',
                    'entity_id' => $occ->id,
                    'action_url' => '/calendar',
                ],
            );
            if ($alert->wasRecentlyCreated) {
                $queued++;
            }
        }

        $this->info("Processed {$due->count()} due occurrences ({$queued} new alerts).");

        return self::SUCCESS;
    }
}
