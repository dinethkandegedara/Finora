<?php

declare(strict_types=1);

namespace App\Domains\Intelligence\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $insight_type
 * @property string $severity
 * @property string $title
 * @property string $summary
 * @property array<int, array<string, mixed>>|null $citations_json
 * @property string $dedup_key
 * @property Carbon|null $dismissed_at
 */
class FinancialInsight extends Model
{
    use BelongsToUser;

    protected $table = 'financial_insights';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'insight_type',
        'severity',
        'title',
        'summary',
        'citations_json',
        'dedup_key',
        'dismissed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'citations_json' => 'array',
            'dismissed_at' => 'datetime',
        ];
    }
}
