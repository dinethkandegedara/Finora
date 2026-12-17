<?php

declare(strict_types=1);

namespace App\Domains\Documents\Models;

use App\Domains\Categories\Traits\HasTags;
use App\Domains\Documents\Enums\DocumentCategory;
use App\Domains\Identity\Models\User;
use App\Shared\Traits\BelongsToUser;
use Database\Factories\FinancialDocumentFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $user_id
 * @property string $public_uuid
 * @property string $title
 * @property DocumentCategory $document_category
 * @property string $storage_disk
 * @property string $storage_path
 * @property string $original_filename
 * @property string $detected_mime_type
 * @property int $file_size_bytes
 * @property string $sha256_checksum
 * @property Carbon|null $document_date
 * @property Carbon|null $expires_at
 * @property string|null $reference_number
 * @property string|null $notes
 * @property bool $is_archived
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, DocumentAttachment> $attachments
 * @property-read Collection<int, DocumentAccessLog> $accessLogs
 */
class FinancialDocument extends Model
{
    use BelongsToUser;

    /** @use HasFactory<FinancialDocumentFactory> */
    use HasFactory;

    use HasTags;

    protected $table = 'financial_documents';

    protected static function newFactory(): FinancialDocumentFactory
    {
        return FinancialDocumentFactory::new();
    }

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'public_uuid',
        'title',
        'document_category',
        'storage_disk',
        'storage_path',
        'original_filename',
        'detected_mime_type',
        'file_size_bytes',
        'sha256_checksum',
        'document_date',
        'expires_at',
        'reference_number',
        'notes',
        'is_archived',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'document_category' => DocumentCategory::class,
            'file_size_bytes' => 'integer',
            'document_date' => 'date',
            'expires_at' => 'date',
            'is_archived' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $doc): void {
            if (empty($doc->public_uuid)) {
                $doc->public_uuid = (string) Str::uuid();
            }
            if (empty($doc->storage_disk)) {
                $doc->storage_disk = 'private';
            }
            if (str_contains((string) $doc->storage_path, '..')) {
                throw new InvalidArgumentException('Document storage_path must not contain directory traversal segments.');
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<DocumentAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(DocumentAttachment::class, 'financial_document_id');
    }

    /** @return HasMany<DocumentAccessLog, $this> */
    public function accessLogs(): HasMany
    {
        return $this->hasMany(DocumentAccessLog::class, 'financial_document_id');
    }
}
