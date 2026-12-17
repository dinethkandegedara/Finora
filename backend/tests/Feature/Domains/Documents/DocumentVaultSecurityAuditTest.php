<?php

declare(strict_types=1);

use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('sanitizes path-traversal filenames, enforces private-only storage, and blocks all cross-tenant document operations', function (): void {
    Storage::fake('private');
    Storage::fake('public');

    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $pdfBytes = "%PDF-1.4\n1 0 obj <<>> endobj\n%%EOF\n";
    $file = UploadedFile::fake()->createWithContent('../../.env.pdf', $pdfBytes);

    $res = $this->actingAs($owner)->post('/api/v1/documents', [
        'file' => $file,
        'title' => 'Traversal Attempt Test',
        'document_category' => 'tax_document',
    ])->assertCreated();

    $docId = (int) $res->json('data.id');
    /** @var FinancialDocument $doc */
    $doc = FinancialDocument::query()->withoutTenantScope()->findOrFail($docId);

    // Path traversal stripped; UUID path strictly on private disk, never public
    expect($doc->storage_path)->not->toContain('..')
        ->and($doc->storage_path)->toStartWith("documents/{$owner->id}/")
        ->and($doc->original_filename)->not->toContain('..')
        ->and($doc->storage_disk)->toBe('private');

    Storage::disk('private')->assertExists($doc->storage_path);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();

    // Cross-tenant access denied across download, preview, update, delete
    $this->actingAs($intruder)->get("/api/v1/documents/{$docId}/download")->assertNotFound();
    $this->actingAs($intruder)->get("/api/v1/documents/{$docId}/preview")->assertNotFound();
    $this->actingAs($intruder)->patchJson("/api/v1/documents/{$docId}", ['title' => 'Tampered'])->assertNotFound();
    $this->actingAs($intruder)->deleteJson("/api/v1/documents/{$docId}")->assertNotFound();
});
