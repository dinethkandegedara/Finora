<?php

declare(strict_types=1);

namespace App\Domains\Reports\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $report_type
 * @property string $format
 * @property string $status
 * @property array<string, mixed>|null $filters_json
 * @property string|null $storage_path
 * @property int|null $file_size_bytes
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ReportExport extends Model
{
    use BelongsToUser;

    protected $table = 'report_exports';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'report_type',
        'format',
        'status',
        'filters_json',
        'storage_path',
        'file_size_bytes',
        'completed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'filters_json' => 'array',
            'file_size_bytes' => 'integer',
            'completed_at' => 'datetime',
        ];
    }
}
