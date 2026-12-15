<?php

declare(strict_types=1);

use App\Domains\Calendar\Enums\OccurrenceStatus;
use App\Domains\Calendar\Models\RecurringSchedule;
use App\Domains\Calendar\Models\ScheduleOccurrence;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates a schedule with 12-month occurrences, edits prospectively without mutating completed history, overrides single occurrence, and cancels future only', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $createRes = $this->actingAs($user)->postJson('/api/v1/recurring-schedules', [
        'title' => 'Apartment Rent',
        'schedule_type' => 'rent',
        'direction' => 'outflow',
        'effective_from_date' => '2026-12-01',
        'expected_amount' => '45000.00',
        'currency_code' => 'USD',
        'recurrence_frequency' => 'monthly',
        'day_of_month' => 1,
    ]);

    $createRes->assertCreated();
    $scheduleId = (int) $createRes->json('data.id');

    // Mark 2026-12-01 as completed
    /** @var ScheduleOccurrence $decOcc */
    $decOcc = ScheduleOccurrence::query()
        ->where('recurring_schedule_id', $scheduleId)
        ->where('due_date', '2026-12-01')
        ->firstOrFail();
    $decOcc->status = OccurrenceStatus::Completed;
    $decOcc->actual_amount = '45000.0000';
    $decOcc->actual_date = '2026-12-01';
    $decOcc->save();

    // Prospective edit effective 2027-01-01 -> 50000.00
    $this->actingAs($user)
        ->patchJson("/api/v1/recurring-schedules/{$scheduleId}", [
            'effective_from_date' => '2027-01-01',
            'expected_amount' => '50000.00',
        ])
        ->assertOk();

    // December completed occurrence MUST remain 45000.0000
    expect($decOcc->fresh()?->expected_amount)->toBe('45000.0000');

    // January occurrence MUST be 50000.0000
    $janOcc = ScheduleOccurrence::query()
        ->where('recurring_schedule_id', $scheduleId)
        ->where('due_date', '2027-01-01')
        ->firstOrFail();
    expect($janOcc->expected_amount)->toBe('50000.0000');

    // Single-occurrence override
    $this->actingAs($user)
        ->patchJson("/api/v1/schedule-occurrences/{$janOcc->id}", [
            'expected_amount' => '52000.00',
            'notes' => 'Includes water bill',
        ])
        ->assertOk()
        ->assertJsonPath('data.is_manual_override', true);

    // Cross-tenant denial (BelongsToUser global scope hides record with 404)
    $this->actingAs($otherUser)
        ->getJson("/api/v1/recurring-schedules/{$scheduleId}")
        ->assertNotFound();

    // Pause, Resume, Cancel (preserving completed Dec occurrence)
    $this->actingAs($user)->postJson("/api/v1/recurring-schedules/{$scheduleId}/pause")->assertOk();
    $this->actingAs($user)->postJson("/api/v1/recurring-schedules/{$scheduleId}/resume")->assertOk();
    $this->actingAs($user)->postJson("/api/v1/recurring-schedules/{$scheduleId}/cancel")->assertOk();

    expect(RecurringSchedule::find($scheduleId)?->status->value)->toBe('cancelled');
    expect($decOcc->fresh()?->status)->toBe(OccurrenceStatus::Completed);
    expect($janOcc->fresh()?->status)->toBe(OccurrenceStatus::Cancelled);
});
