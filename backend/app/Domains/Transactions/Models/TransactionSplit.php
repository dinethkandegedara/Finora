<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Models;

use App\Domains\Categories\Models\Category;
use App\Domains\Categories\Traits\HasTags;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $transaction_id
 * @property int $category_id
 * @property string $amount
 * @property string $base_amount
 * @property string|null $memo
 * @property int $sort_order
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Transaction $transaction
 * @property-read Category $category
 */
class TransactionSplit extends Model
{
    use BelongsToUser;
    use HasTags;

    protected $table = 'transaction_splits';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'transaction_id',
        'category_id',
        'amount',
        'base_amount',
        'memo',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
}
