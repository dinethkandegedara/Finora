<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Models;

use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $normalized_name
 * @property int|null $default_category_id
 * @property string|null $website_url
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Merchant extends Model
{
    use BelongsToUser;

    protected $table = 'merchants';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'name',
        'normalized_name',
        'default_category_id',
        'website_url',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $merchant): void {
            $merchant->normalized_name = self::normalizeName($merchant->name);
        });
    }

    public static function normalizeName(string $name): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($name))) ?? mb_strtolower(trim($name));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function defaultCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'default_category_id');
    }

    /** @return HasMany<ExpenseDetail, $this> */
    public function expenseDetails(): HasMany
    {
        return $this->hasMany(ExpenseDetail::class, 'merchant_id');
    }
}
