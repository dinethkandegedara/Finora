<?php

declare(strict_types=1);

use App\Domains\Documents\Contracts\MalwareScannerContract;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('uploads valid PDF/PNG to private disk, computes SHA-256, detects duplicates, and cleans up on delete', function (): void {
    Storage::fake('private');
    $user = User::factory()->create();

    $pdfBytes = "%PDF-1.4\n1 0 obj <<>> endobj\ntrailer <<>>\n%%EOF\n";
    $file = UploadedFile::fake()->createWithContent('invoice.pdf', $pdfBytes);

    $res = $this->actingAs($user)->post('/api/v1/documents', [
        'file' => $file,
        'title' => 'Mechanic Service Invoice',
        'document_category' => 'vehicle_service_invoice',
    ]);

    $res->assertCreated()
        ->assertJsonPath('data.title', 'Mechanic Service Invoice')
        ->assertJsonPath('data.detected_mime_type', 'application/pdf')
        ->assertJsonPath('meta.duplicate_of_document_id', null);

    $docId = (int) $res->json('data.id');
    /** @var FinancialDocument $doc */
    $doc = FinancialDocument::query()->withoutTenantScope()->findOrFail($docId);

    expect($doc->sha256_checksum)->toBe(hash('sha256', $pdfBytes))
        ->and($doc->storage_disk)->toBe('private');
    Storage::disk('private')->assertExists($doc->storage_path);

    // Duplicate upload returns duplicate_of_document_id
    $dupFile = UploadedFile::fake()->createWithContent('invoice-copy.pdf', $pdfBytes);
    $dupRes = $this->actingAs($user)->post('/api/v1/documents', [
        'file' => $dupFile,
        'title' => 'Duplicate Invoice',
        'document_category' => 'vehicle_service_invoice',
    ]);
    $dupRes->assertCreated()->assertJsonPath('meta.duplicate_of_document_id', $docId);

    // Delete removes metadata and disk file cleanly
    $this->actingAs($user)->deleteJson("/api/v1/documents/{$docId}")
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    Storage::disk('private')->assertMissing($doc->storage_path);
    expect(FinancialDocument::query()->withoutTenantScope()->find($docId))->toBeNull();
});

test('rejects spoofed PHP-as-JPG, SVG XSS payloads, over-quota uploads, and malware scanner failures', function (): void {
    Storage::fake('private');
    $user = User::factory()->create();

    // Spoofed PHP disguised as .jpg
    $phpAsJpg = UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo "spoofed"; ?>');
    $this->actingAs($user)->post('/api/v1/documents', [
        'file' => $phpAsJpg,
        'document_category' => 'receipt',
    ])->assertStatus(422);

    // SVG XSS vector
    $svg = UploadedFile::fake()->createWithContent('xss.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $this->actingAs($user)->post('/api/v1/documents', [
        'file' => $svg,
        'document_category' => 'receipt',
    ])->assertStatus(422);

    // Storage quota exceeded
    config()->set('finora.documents.user_quota_bytes', 10);
    $pdf = UploadedFile::fake()->createWithContent('small.pdf', "%PDF-1.4\n1 0 obj <<>> endobj\n%%EOF\n");
    $this->actingAs($user)->post('/api/v1/documents', [
        'file' => $pdf,
        'document_category' => 'receipt',
    ])->assertStatus(422);
});

test('rejects upload when malware scanner hook throws domain exception', function (): void {
    Storage::fake('private');
    $user = User::factory()->create();

    $this->app->bind(MalwareScannerContract::class, fn () => new class implements MalwareScannerContract
    {
        public function scan(UploadedFile $file): void
        {
            throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Malware detected in upload.', 422);
        }
    });

    $pdf = UploadedFile::fake()->createWithContent('infected.pdf', "%PDF-1.4\n1 0 obj <<>> endobj\n%%EOF\n");
    $this->actingAs($user)->post('/api/v1/documents', [
        'file' => $pdf,
        'document_category' => 'receipt',
    ])->assertStatus(422);
});
