<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Models;

use App\Domains\Categories\Models\Category;
use App\Domains\Expenses\Enums\SpendingLimitPeriod;
use App\Domains\Expenses\Enums\SpendingLimitScope;
use App\Domains\Identity\Models\User;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property SpendingLimitScope $scope_type
 * @property int|null $category_id
 * @property int|null $merchant_id
 * @property SpendingLimitPeriod $period_type
 * @property string $limit_amount
 * @property string $currency_code
 * @property int $warning_threshold_percent
 * @property bool $is_active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Category|null $category
 * @property-read Merchant|null $merchant
 */
class SpendingLimit extends Model
{
    use BelongsToUser;

    protected $table = 'spending_limits';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'name',
        'scope_type',
        'category_id',
        'merchant_id',
        'period_type',
        'limit_amount',
        'currency_code',
        'warning_threshold_percent',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scope_type' => SpendingLimitScope::class,
            'period_type' => SpendingLimitPeriod::class,
            'warning_threshold_percent' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /** @return BelongsTo<Merchant, $this> */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class, 'merchant_id');
    }
}
