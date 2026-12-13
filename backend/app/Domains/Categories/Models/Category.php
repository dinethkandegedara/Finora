<?php

declare(strict_types=1);

namespace App\Domains\Categories\Models;

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Shared\Traits\BelongsToUser;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $ledger_account_id
 * @property int|null $parent_id
 * @property CategoryDomainType $domain_type
 * @property string $name
 * @property string $slug
 * @property string $icon_key
 * @property string $color_token
 * @property string|null $description
 * @property int $depth
 * @property int $sort_order
 * @property bool $is_system
 * @property bool $is_archived
 * @property Carbon|null $archived_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read LedgerAccount $ledgerAccount
 * @property-read Category|null $parent
 * @property-read Collection<int, Category> $children
 */
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use BelongsToUser, HasFactory;

    public const MAX_DEPTH = 2;

    protected $table = 'categories';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'ledger_account_id',
        'parent_id',
        'domain_type',
        'name',
        'slug',
        'icon_key',
        'color_token',
        'description',
        'depth',
        'sort_order',
        'is_system',
        'is_archived',
        'archived_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'domain_type' => CategoryDomainType::class,
            'depth' => 'integer',
            'sort_order' => 'integer',
            'is_system' => 'boolean',
            'is_archived' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    protected static function newFactory(): CategoryFactory
    {
        return CategoryFactory::new();
    }

    /**
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function descendants(): HasMany
    {
        return $this->children()->with('descendants');
    }
}
