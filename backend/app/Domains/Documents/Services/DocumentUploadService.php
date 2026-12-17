<?php

declare(strict_types=1);

namespace App\Domains\Documents\Services;

use App\Domains\Documents\Contracts\MalwareScannerContract;
use App\Domains\Documents\Enums\DocumentAccessAction;
use App\Domains\Documents\Enums\DocumentCategory;
use App\Domains\Documents\Models\DocumentAccessLog;
use App\Domains\Documents\Models\DocumentAttachment;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class DocumentUploadService
{
    /**
     * Strict allow-list mapping server-detected magic-byte MIME types to safe extensions.
     *
     * @var array<string, string>
     */
    public const ALLOWED_MIMES = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly MalwareScannerContract $malwareScanner,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{document: FinancialDocument, duplicate_of_document_id: int|null}
     */
    public function upload(
        User $user,
        UploadedFile $file,
        array $metadata,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $contents = $file->get();
        if ($contents === '' || $contents === false) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Uploaded file could not be read.',
                422,
                ['file' => ['DOCUMENT_MIME_INVALID']],
            );
        }

        // 1. Magic-byte MIME verification via finfo
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->buffer($contents);

        if (! array_key_exists($detectedMime, self::ALLOWED_MIMES)) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Unsupported or spoofed file type. Allowed formats: PDF, JPEG, PNG, WebP.',
                422,
                ['file' => ['DOCUMENT_MIME_INVALID']],
            );
        }

        $safeExt = self::ALLOWED_MIMES[$detectedMime];

        // 2. Per-file size limit & per-user storage quota
        $fileSize = strlen($contents);
        $maxFileBytes = (int) config('finora.documents.max_file_size_bytes', 10 * 1024 * 1024);
        if ($fileSize <= 0 || $fileSize > $maxFileBytes) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                sprintf('File size exceeds the maximum allowed limit of %d MB.', (int) round($maxFileBytes / (1024 * 1024))),
                422,
                ['file' => ['FILE_SIZE_EXCEEDED']],
            );
        }

        $quotaBytes = (int) config('finora.documents.user_quota_bytes', 500 * 1024 * 1024);
        $usedBytes = (int) FinancialDocument::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->sum('file_size_bytes');

        if (($usedBytes + $fileSize) > $quotaBytes) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Your private document storage quota has been exceeded.',
                422,
                ['file' => ['STORAGE_QUOTA_EXCEEDED']],
            );
        }

        // 3. Malware scanner hook
        $this->malwareScanner->scan($file);

        // 4. SHA-256 checksum & duplicate detection
        $checksum = hash('sha256', $contents);
        $existingDuplicate = FinancialDocument::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('sha256_checksum', $checksum)
            ->first();

        // 5. Sanitize display filename & generate UUID-only private storage path
        $rawName = (string) $file->getClientOriginalName();
        $baseName = basename(str_replace('\\', '/', $rawName));
        $sanitizedName = preg_replace('/[\x00-\x1F\x7F]/u', '', $baseName) ?: ('document.'.$safeExt);
        $sanitizedName = Str::limit($sanitizedName, 255, '');

        $uuid = (string) Str::uuid();
        $now = now();
        $storagePath = sprintf(
            'documents/%d/%s/%s/%s.%s',
            $user->id,
            $now->format('Y'),
            $now->format('m'),
            $uuid,
            $safeExt,
        );

        $disk = Storage::disk('private');
        $disk->put($storagePath, $contents);

        try {
            $document = DB::transaction(function () use (
                $user,
                $uuid,
                $metadata,
                $storagePath,
                $sanitizedName,
                $detectedMime,
                $fileSize,
                $checksum,
                $ipAddress,
                $userAgent,
            ): FinancialDocument {
                $category = DocumentCategory::from((string) ($metadata['document_category'] ?? DocumentCategory::Other->value));
                $title = trim((string) ($metadata['title'] ?? ''));
                if ($title === '') {
                    $title = Str::limit(pathinfo($sanitizedName, PATHINFO_FILENAME) ?: 'Untitled Document', 180, '');
                }

                $doc = FinancialDocument::query()->create([
                    'user_id' => $user->id,
                    'public_uuid' => $uuid,
                    'title' => $title,
                    'document_category' => $category,
                    'storage_disk' => 'private',
                    'storage_path' => $storagePath,
                    'original_filename' => $sanitizedName,
                    'detected_mime_type' => $detectedMime,
                    'file_size_bytes' => $fileSize,
                    'sha256_checksum' => $checksum,
                    'document_date' => isset($metadata['document_date']) && $metadata['document_date'] !== '' ? (string) $metadata['document_date'] : null,
                    'expires_at' => isset($metadata['expires_at']) && $metadata['expires_at'] !== '' ? (string) $metadata['expires_at'] : null,
                    'reference_number' => isset($metadata['reference_number']) && $metadata['reference_number'] !== '' ? (string) $metadata['reference_number'] : null,
                    'notes' => isset($metadata['notes']) && $metadata['notes'] !== '' ? (string) $metadata['notes'] : null,
                    'is_archived' => false,
                ]);

                if (isset($metadata['tag_ids']) && is_array($metadata['tag_ids'])) {
                    /** @var list<int> $tagIds */
                    $tagIds = array_values(array_map(intval(...), $metadata['tag_ids']));
                    $doc->syncUserTags($user, $tagIds);
                }

                DocumentAccessLog::query()->create([
                    'user_id' => $user->id,
                    'financial_document_id' => $doc->id,
                    'action' => DocumentAccessAction::Uploaded,
                    'ip_address' => $ipAddress,
                    'user_agent' => $userAgent !== null ? Str::limit($userAgent, 512, '') : null,
                ]);

                if (! empty($metadata['attachable_type']) && ! empty($metadata['attachable_id'])) {
                    DocumentAttachment::query()->firstOrCreate([
                        'user_id' => $user->id,
                        'financial_document_id' => $doc->id,
                        'attachable_type' => (string) $metadata['attachable_type'],
                        'attachable_id' => (int) $metadata['attachable_id'],
                    ]);
                }

                $this->auditLogger->record(
                    eventType: 'document.uploaded',
                    userId: $user->id,
                    auditableType: FinancialDocument::class,
                    auditableId: $doc->id,
                    newValues: [
                        'title' => $doc->title,
                        'document_category' => $doc->document_category->value,
                        'file_size_bytes' => $doc->file_size_bytes,
                        'detected_mime_type' => $doc->detected_mime_type,
                    ],
                );

                return $doc->load('tags')->loadCount('attachments');
            });
        } catch (Throwable $e) {
            if ($disk->exists($storagePath)) {
                $disk->delete($storagePath);
            }

            throw $e;
        }

        return [
            'document' => $document,
            'duplicate_of_document_id' => $existingDuplicate?->id,
        ];
    }

    public function delete(User $user, FinancialDocument $document): void
    {
        $disk = Storage::disk($document->storage_disk ?: 'private');
        $path = $document->storage_path;
        $docId = $document->id;
        $title = $document->title;

        DB::transaction(function () use ($user, $document, $docId, $title): void {
            $document->attachments()->delete();
            $document->tags()->detach();
            $document->delete();

            $this->auditLogger->record(
                eventType: 'document.deleted',
                userId: $user->id,
                auditableType: FinancialDocument::class,
                auditableId: $docId,
                oldValues: ['title' => $title],
            );
        });

        if ($disk->exists($path)) {
            $disk->delete($path);
        }
    }
}
