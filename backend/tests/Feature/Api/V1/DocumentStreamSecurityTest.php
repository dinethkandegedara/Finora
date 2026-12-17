<?php

declare(strict_types=1);

use App\Domains\Documents\Enums\DocumentAccessAction;
use App\Domains\Documents\Models\DocumentAccessLog;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('streams download and preview with security headers, logs access, reports storage usage, and blocks cross-tenant access', function (): void {
    Storage::fake('private');
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $pdfBytes = "%PDF-1.4\n1 0 obj <<>> endobj\n%%EOF\n";
    $upload = $this->actingAs($owner)->post('/api/v1/documents', [
        'file' => UploadedFile::fake()->createWithContent('pawn-ticket.pdf', $pdfBytes),
        'title' => 'Pawn Ticket',
        'document_category' => 'gold_pawn_ticket',
    ])->assertCreated();

    $docId = (int) $upload->json('data.id');

    // Owner download
    $dl = $this->actingAs($owner)->get("/api/v1/documents/{$docId}/download");
    $dl->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Type', 'application/pdf');
    expect((string) $dl->headers->get('Content-Disposition'))->toContain('attachment');
    expect((string) $dl->headers->get('Cache-Control'))->toContain('no-store');

    // Owner preview
    $pv = $this->actingAs($owner)->get("/api/v1/documents/{$docId}/preview");
    $pv->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
    expect((string) $pv->headers->get('Content-Disposition'))->toContain('inline');

    // Access logs recorded for uploaded, downloaded, previewed
    $actions = DocumentAccessLog::query()
        ->withoutTenantScope()
        ->where('financial_document_id', $docId)
        ->pluck('action')
        ->map(static fn (DocumentAccessAction $a): string => $a->value)
        ->all();
    expect($actions)->toContain('uploaded', 'downloaded', 'previewed');

    // Storage usage
    $this->actingAs($owner)->getJson('/api/v1/documents/storage-usage')
        ->assertOk()
        ->assertJsonPath('data.document_count', 1)
        ->assertJsonPath('data.used_bytes', strlen($pdfBytes));

    // Cross-tenant denial (404/403)
    $this->actingAs($intruder)->get("/api/v1/documents/{$docId}/download")->assertStatus(404);
    $this->actingAs($intruder)->get("/api/v1/documents/{$docId}/preview")->assertStatus(404);

    // Unauthenticated denial
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/documents/{$docId}/download")->assertUnauthorized();

    // Missing underlying disk file returns structured 404
    $doc = FinancialDocument::query()->withoutTenantScope()->findOrFail($docId);
    Storage::disk('private')->delete($doc->storage_path);
    $this->actingAs($owner)->getJson("/api/v1/documents/{$docId}/download")->assertNotFound();
});
