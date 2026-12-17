<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('creates and deletes saved report presets and generates downloadable CSV and PDF exports', function (): void {
    Storage::fake('private');
    $this->seed(CurrencySeeder::class);
    $user = User::factory()->create();

    // Save preset
    $presetRes = $this->actingAs($user)->postJson('/api/v1/reports/presets', [
        'name' => 'Monthly Executive P&L',
        'report_type' => 'income_statement',
        'filters_json' => ['preset' => 'this_month'],
        'is_pinned' => true,
    ])->assertCreated();

    $presetId = (int) $presetRes->json('data.id');
    $this->actingAs($user)->getJson('/api/v1/reports/presets')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($user)->deleteJson("/api/v1/reports/presets/{$presetId}")->assertOk();

    // Generate CSV export & download
    $csvRes = $this->actingAs($user)->postJson('/api/v1/reports/exports', [
        'report_type' => 'income_statement',
        'format' => 'csv',
        'filters' => ['preset' => 'this_month'],
    ])->assertCreated();

    $csvId = (int) $csvRes->json('data.id');
    $this->actingAs($user)->get("/api/v1/reports/exports/{$csvId}/download")
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // Generate PDF export & download
    $pdfRes = $this->actingAs($user)->postJson('/api/v1/reports/exports', [
        'report_type' => 'net_worth',
        'format' => 'pdf',
    ])->assertCreated();

    $pdfId = (int) $pdfRes->json('data.id');
    $this->actingAs($user)->get("/api/v1/reports/exports/{$pdfId}/download")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});
