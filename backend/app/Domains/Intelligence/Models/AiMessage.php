<?php

declare(strict_types=1);

namespace App\Domains\Intelligence\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class AiMessage extends Model
{
    use BelongsToUser;

    public const UPDATED_AT = null;

    protected $table = 'ai_messages';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'ai_conversation_id',
        'role',
        'content',
        'citations_json',
        'provider',
        'tokens_used',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'citations_json' => 'array',
            'tokens_used' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
