<?php

declare(strict_types=1);

namespace App\Domains\Automation\Models;

use App\Domains\Automation\Enums\AlertSeverity;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $alert_type
 * @property AlertSeverity $severity
 * @property string $title
 * @property string $body
 * @property string $dedup_key
 * @property string|null $entity_type
 * @property int|null $entity_id
 * @property string|null $action_url
 * @property array<string, mixed>|null $metadata_json
 * @property Carbon|null $read_at
 * @property Carbon|null $dismissed_at
 */
class FinancialAlert extends Model
{
    use BelongsToUser;

    protected $table = 'financial_alerts';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'alert_type',
        'severity',
        'title',
        'body',
        'dedup_key',
        'entity_type',
        'entity_id',
        'action_url',
        'metadata_json',
        'read_at',
        'dismissed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'severity' => AlertSeverity::class,
            'metadata_json' => 'array',
            'read_at' => 'datetime',
            'dismissed_at' => 'datetime',
        ];
    }
}
