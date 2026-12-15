<?php

declare(strict_types=1);

namespace App\Domains\Assets\Models;

use App\Domains\Assets\Enums\CostBasisMethod;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $asset_id
 * @property string|null $ticker_symbol
 * @property string|null $exchange_name
 * @property CostBasisMethod $cost_basis_method
 * @property string $total_quantity
 * @property string $average_unit_cost
 * @property string $latest_unit_price
 * @property Carbon|null $price_updated_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Asset $asset
 * @property-read Collection<int, InvestmentLot> $lots
 */
class InvestmentHolding extends Model
{
    use BelongsToUser;

    protected $table = 'investment_holdings';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'asset_id',
        'ticker_symbol',
        'exchange_name',
        'cost_basis_method',
        'total_quantity',
        'average_unit_cost',
        'latest_unit_price',
        'price_updated_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cost_basis_method' => CostBasisMethod::class,
            'price_updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /** @return HasMany<InvestmentLot, $this> */
    public function lots(): HasMany
    {
        return $this->hasMany(InvestmentLot::class, 'investment_holding_id');
    }
}
