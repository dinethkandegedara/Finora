<?php

declare(strict_types=1);

use App\Domains\Activities\Enums\ActivityType;
use App\Domains\Activities\Models\ActivitySummary;
use App\Domains\Activities\Models\IncomeActivity;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('persists all 7 activity types, summary entries, and enforces tenant isolation', function (): void {
    $this->seed(CurrencySeeder::class);

    $userA = User::factory()->create();
    $userB = User::factory()->create();

    foreach (ActivityType::cases() as $type) {
        $act = IncomeActivity::factory()->create([
            'user_id' => $userA->id,
            'name' => 'Activity '.$type->value,
            'activity_type' => $type,
        ]);
        expect($act->activity_type)->toBe($type);
    }

    $delivery = IncomeActivity::factory()->create(['user_id' => $userA->id]);
    $summary = ActivitySummary::query()->create([
        'user_id' => $userA->id,
        'income_activity_id' => $delivery->id,
        'period_start_date' => '2026-12-01',
        'period_end_date' => '2026-12-07',
        'gross_revenue' => '450.0000',
        'operating_costs' => '85.0000',
        'distance_km' => '210.50',
        'working_hours' => '22.00',
        'trip_or_job_count' => 42,
    ]);

    expect($summary->activity?->id)->toBe($delivery->id);
    expect($userA->can('view', $delivery))->toBeTrue();
    expect($userB->can('view', $delivery))->toBeFalse();
});
