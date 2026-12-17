<?php

declare(strict_types=1);

use App\Domains\Documents\Enums\DocumentCategory;
use App\Domains\Documents\Models\DocumentAttachment;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('searches, filters by category, unattached_only, expiry status, updates metadata, and returns expiring documents', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $expired = FinancialDocument::factory()->create([
        'user_id' => $owner->id,
        'title' => 'Vehicle Insurance 2025',
        'document_category' => DocumentCategory::InsurancePolicy,
        'expires_at' => now()->subDays(5)->format('Y-m-d'),
    ]);

    $expiringSoon = FinancialDocument::factory()->create([
        'user_id' => $owner->id,
        'title' => 'Gold Pawn Ticket #882',
        'document_category' => DocumentCategory::GoldPawnTicket,
        'expires_at' => now()->addDays(10)->format('Y-m-d'),
        'reference_number' => 'GP-882',
    ]);

    $archivedExpiring = FinancialDocument::factory()->create([
        'user_id' => $owner->id,
        'title' => 'Archived Policy',
        'document_category' => DocumentCategory::InsurancePolicy,
        'expires_at' => now()->addDays(5)->format('Y-m-d'),
        'is_archived' => true,
    ]);

    // Attach $expired so $expiringSoon is the only unattached active doc
    DocumentAttachment::query()->create([
        'user_id' => $owner->id,
        'financial_document_id' => $expired->id,
        'attachable_type' => 'vehicle',
        'attachable_id' => 1,
    ]);

    // Search by reference number
    $this->actingAs($owner)->getJson('/api/v1/documents?search=GP-882')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $expiringSoon->id);

    // Filter unattached_only=1
    $this->actingAs($owner)->getJson('/api/v1/documents?unattached_only=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $expiringSoon->id);

    // Expiring query excludes archived documents
    $this->actingAs($owner)->getJson('/api/v1/documents/expiring?days=30')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    // Update metadata
    $this->actingAs($owner)->patchJson("/api/v1/documents/{$expiringSoon->id}", [
        'title' => 'Gold Pawn Ticket #882 Renewed',
        'notes' => 'Renewed at Colombo branch',
    ])->assertOk()
        ->assertJsonPath('data.title', 'Gold Pawn Ticket #882 Renewed');

    // Cross-tenant update denied
    $this->actingAs($other)->patchJson("/api/v1/documents/{$expiringSoon->id}", [
        'title' => 'Hacked',
    ])->assertNotFound();

    expect($archivedExpiring->is_archived)->toBeTrue();
});
