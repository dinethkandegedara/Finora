<?php

declare(strict_types=1);

namespace App\Domains\Reports\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $report_type
 * @property array<string, mixed>|null $filters_json
 * @property bool $is_pinned
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class SavedReportPreset extends Model
{
    use BelongsToUser;

    protected $table = 'saved_report_presets';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'name',
        'report_type',
        'filters_json',
        'is_pinned',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'filters_json' => 'array',
            'is_pinned' => 'boolean',
        ];
    }
}
