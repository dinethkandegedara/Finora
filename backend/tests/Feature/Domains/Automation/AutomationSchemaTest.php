<?php

declare(strict_types=1);

use App\Domains\Automation\Enums\AlertSeverity;
use App\Domains\Automation\Models\AutomationRule;
use App\Domains\Automation\Models\FinancialAlert;
use App\Domains\Automation\Models\NotificationPreference;
use App\Domains\Automation\Models\ScheduledReportSubscription;
use App\Domains\Identity\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('creates notification preferences, deduplicated financial alerts, automation rules, and subscriptions', function (): void {
    $user = User::factory()->create();

    NotificationPreference::query()->create([
        'user_id' => $user->id,
        'alert_type' => 'bill_due',
        'in_app_enabled' => true,
        'email_enabled' => false,
    ]);

    $alert = FinancialAlert::query()->create([
        'user_id' => $user->id,
        'alert_type' => 'bill_due',
        'severity' => AlertSeverity::Warning,
        'title' => 'Rent Due in 3 Days',
        'body' => 'Apartment Rent is due soon.',
        'dedup_key' => 'bill_due:1:2026-12-20',
    ]);

    expect($alert->severity)->toBe(AlertSeverity::Warning);

    // Dedup key uniqueness
    expect(fn () => FinancialAlert::query()->create([
        'user_id' => $user->id,
        'alert_type' => 'bill_due',
        'severity' => AlertSeverity::Warning,
        'title' => 'Duplicate',
        'body' => 'Duplicate',
        'dedup_key' => 'bill_due:1:2026-12-20',
    ]))->toThrow(QueryException::class);

    $rule = AutomationRule::query()->create([
        'user_id' => $user->id,
        'name' => 'Auto-tag Uber Rides',
        'priority' => 10,
        'conditions_json' => [['field' => 'description', 'op' => 'contains', 'value' => 'Uber']],
        'actions_json' => [['type' => 'add_tag', 'tag_id' => 1]],
    ]);

    expect($rule->refresh()->is_active)->toBeTrue();

    $sub = ScheduledReportSubscription::query()->create([
        'user_id' => $user->id,
        'name' => 'Monthly P&L Digest',
        'report_type' => 'income_statement',
        'cadence' => 'monthly',
        'format' => 'pdf',
    ]);

    expect($sub->refresh()->is_active)->toBeTrue();
});
