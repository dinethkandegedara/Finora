<?php

declare(strict_types=1);

namespace App\Domains\Intelligence\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiConversation extends Model
{
    use BelongsToUser;

    protected $table = 'ai_conversations';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'title',
        'message_count',
    ];

    /** @return HasMany<AiMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'ai_conversation_id')->orderBy('created_at');
    }
}
