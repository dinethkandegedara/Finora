<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Models;

use App\Domains\Transactions\Enums\TransactionType;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property TransactionType $transaction_type
 * @property int|null $financial_account_id
 * @property int|null $counter_account_id
 * @property int|null $category_id
 * @property string|null $default_amount
 * @property string|null $currency_code
 * @property string|null $payee
 * @property string|null $description
 * @property string|null $notes
 * @property list<array<string, mixed>>|null $default_splits_json
 * @property list<int>|null $default_tag_ids
 * @property int $usage_count
 * @property Carbon|null $last_used_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class TransactionTemplate extends Model
{
    use BelongsToUser;

    protected $table = 'transaction_templates';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'name',
        'transaction_type',
        'financial_account_id',
        'counter_account_id',
        'category_id',
        'default_amount',
        'currency_code',
        'payee',
        'description',
        'notes',
        'default_splits_json',
        'default_tag_ids',
        'usage_count',
        'last_used_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transaction_type' => TransactionType::class,
            'default_splits_json' => 'array',
            'default_tag_ids' => 'array',
            'usage_count' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }
}
