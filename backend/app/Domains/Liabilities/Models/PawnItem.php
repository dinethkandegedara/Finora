<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $pawn_pledge_id
 * @property string $item_description
 * @property int $quantity
 * @property string $karat_purity
 * @property string $gross_weight_grams
 * @property string $stone_deduction_grams
 * @property string $net_gold_weight_grams
 * @property string|null $assessed_value
 * @property int|null $linked_asset_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class PawnItem extends Model
{
    use BelongsToUser;

    protected $table = 'pawn_items';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'pawn_pledge_id',
        'item_description',
        'quantity',
        'karat_purity',
        'gross_weight_grams',
        'stone_deduction_grams',
        'net_gold_weight_grams',
        'assessed_value',
        'linked_asset_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    /** @return BelongsTo<PawnPledge, $this> */
    public function pledge(): BelongsTo
    {
        return $this->belongsTo(PawnPledge::class, 'pawn_pledge_id');
    }
}
