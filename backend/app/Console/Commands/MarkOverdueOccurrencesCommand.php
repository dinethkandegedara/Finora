<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Calendar\Services\OccurrenceLifecycleService;
use Illuminate\Console\Command;

final class MarkOverdueOccurrencesCommand extends Command
{
    protected $signature = 'finora:mark-overdue-occurrences {--date= : Optional YYYY-MM-DD reference date}';

    protected $description = 'Transition upcoming/due schedule occurrences past their due date to overdue';

    public function handle(OccurrenceLifecycleService $service): int
    {
        $dateOption = $this->option('date');
        $asOf = is_string($dateOption) && $dateOption !== '' ? $dateOption : null;

        $result = $service->transitionOverdueAndDue($asOf);

        $this->info("Marked {$result['marked_overdue']} overdue and {$result['marked_due']} due occurrences.");

        return self::SUCCESS;
    }
}
