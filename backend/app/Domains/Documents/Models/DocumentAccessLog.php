<?php

declare(strict_types=1);

namespace App\Domains\Documents\Models;

use App\Domains\Documents\Enums\DocumentAccessAction;
use App\Domains\Identity\Models\User;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $user_id
 * @property int $financial_document_id
 * @property DocumentAccessAction $action
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
class DocumentAccessLog extends Model
{
    use BelongsToUser;

    public const UPDATED_AT = null;

    protected $table = 'document_access_logs';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'financial_document_id',
        'action',
        'ip_address',
        'user_agent',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'action' => DocumentAccessAction::class,
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('DocumentAccessLog records are append-only and cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new LogicException('DocumentAccessLog records are append-only and cannot be deleted.');
        });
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
