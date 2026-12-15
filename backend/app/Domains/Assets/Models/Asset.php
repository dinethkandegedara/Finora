<?php

declare(strict_types=1);

namespace App\Domains\Assets\Models;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Assets\Enums\AssetStatus;
use App\Domains\Assets\Enums\AssetType;
use App\Domains\Assets\Enums\DepreciationMethod;
use App\Domains\Assets\Enums\PledgeStatus;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Liabilities\Models\Liability;
use App\Shared\Traits\BelongsToUser;
use Database\Factories\AssetFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $ledger_account_id
 * @property int|null $category_id
 * @property int|null $linked_financial_account_id
 * @property string $name
 * @property AssetType $asset_type
 * @property string $currency_code
 * @property Carbon $acquisition_date
 * @property string $acquisition_cost
 * @property string $current_valuation
 * @property Carbon $last_valued_at
 * @property string $ownership_percentage
 * @property DepreciationMethod $depreciation_method
 * @property int|null $useful_life_months
 * @property string $salvage_value
 * @property bool $is_liquid
 * @property PledgeStatus $pledge_status
 * @property AssetStatus $status
 * @property Carbon|null $disposed_at
 * @property array<string, mixed>|null $metadata
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, AssetValuation> $valuations
 * @property-read InvestmentHolding|null $investmentHolding
 * @property-read Collection<int, Liability> $linkedLiabilities
 */
class Asset extends Model
{
    use BelongsToUser;

    /** @use HasFactory<AssetFactory> */
    use HasFactory;

    protected $table = 'assets';

    protected static function newFactory(): AssetFactory
    {
        return AssetFactory::new();
    }

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'ledger_account_id',
        'category_id',
        'linked_financial_account_id',
        'name',
        'asset_type',
        'currency_code',
        'acquisition_date',
        'acquisition_cost',
        'current_valuation',
        'last_valued_at',
        'ownership_percentage',
        'depreciation_method',
        'useful_life_months',
        'salvage_value',
        'is_liquid',
        'pledge_status',
        'status',
        'disposed_at',
        'metadata',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'asset_type' => AssetType::class,
            'depreciation_method' => DepreciationMethod::class,
            'pledge_status' => PledgeStatus::class,
            'status' => AssetStatus::class,
            'acquisition_date' => 'date',
            'last_valued_at' => 'date',
            'disposed_at' => 'date',
            'useful_life_months' => 'integer',
            'is_liquid' => 'boolean',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<LedgerAccount, $this> */
    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /** @return BelongsTo<FinancialAccount, $this> */
    public function linkedFinancialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'linked_financial_account_id');
    }

    /** @return HasMany<AssetValuation, $this> */
    public function valuations(): HasMany
    {
        return $this->hasMany(AssetValuation::class, 'asset_id');
    }

    /** @return HasOne<InvestmentHolding, $this> */
    public function investmentHolding(): HasOne
    {
        return $this->hasOne(InvestmentHolding::class, 'asset_id');
    }

    /** @return HasMany<Liability, $this> */
    public function linkedLiabilities(): HasMany
    {
        return $this->hasMany(Liability::class, 'linked_asset_id');
    }
}
