<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $import_batch_id
 * @property int $row_number
 * @property array<string, mixed> $raw_data_json
 * @property array<string, mixed>|null $normalized_json
 * @property string $status
 * @property list<string>|null $error_messages_json
 * @property int|null $matched_transaction_id
 * @property int|null $created_transaction_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ImportBatch $batch
 */
class ImportRow extends Model
{
    use BelongsToUser;

    protected $table = 'import_rows';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'import_batch_id',
        'row_number',
        'raw_data_json',
        'normalized_json',
        'status',
        'error_messages_json',
        'matched_transaction_id',
        'created_transaction_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'raw_data_json' => 'array',
            'normalized_json' => 'array',
            'error_messages_json' => 'array',
        ];
    }

    /**
     * @return BelongsTo<ImportBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }
}
