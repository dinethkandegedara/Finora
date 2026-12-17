<?php

declare(strict_types=1);

namespace App\Domains\Documents\Models;

use App\Domains\Identity\Models\User;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $financial_document_id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property Carbon $created_at
 * @property-read FinancialDocument $document
 */
class DocumentAttachment extends Model
{
    use BelongsToUser;

    public const UPDATED_AT = null;

    protected $table = 'document_attachments';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'financial_document_id',
        'attachable_type',
        'attachable_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'attachable_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<FinancialDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(FinancialDocument::class, 'financial_document_id');
    }
}
