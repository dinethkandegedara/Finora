<?php

declare(strict_types=1);

namespace App\Domains\Assets\Models;

use App\Domains\Assets\Enums\ValuationMethod;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $asset_id
 * @property Carbon $valuation_date
 * @property string $valued_amount
 * @property ValuationMethod $valuation_method
 * @property string|null $notes
 * @property Carbon $created_at
 */
class AssetValuation extends Model
{
    use BelongsToUser;

    public const UPDATED_AT = null;

    protected $table = 'asset_valuations';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'asset_id',
        'valuation_date',
        'valued_amount',
        'valuation_method',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'valuation_date' => 'date',
            'valuation_method' => ValuationMethod::class,
        ];
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }
}
