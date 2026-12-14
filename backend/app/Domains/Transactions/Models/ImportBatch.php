<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Models;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $financial_account_id
 * @property string $original_filename
 * @property string $storage_path
 * @property string $status
 * @property array<string, mixed>|null $column_mapping_json
 * @property array<string, mixed>|null $options_json
 * @property int $total_rows
 * @property int $valid_rows
 * @property int $duplicate_rows
 * @property int $error_rows
 * @property int $imported_rows
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read FinancialAccount $financialAccount
 * @property-read Collection<int, ImportRow> $rows
 */
class ImportBatch extends Model
{
    use BelongsToUser;

    protected $table = 'import_batches';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'financial_account_id',
        'original_filename',
        'storage_path',
        'status',
        'column_mapping_json',
        'options_json',
        'total_rows',
        'valid_rows',
        'duplicate_rows',
        'error_rows',
        'imported_rows',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'column_mapping_json' => 'array',
            'options_json' => 'array',
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'duplicate_rows' => 'integer',
            'error_rows' => 'integer',
            'imported_rows' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<FinancialAccount, $this>
     */
    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    /**
     * @return HasMany<ImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class, 'import_batch_id')->orderBy('row_number');
    }
}
