<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Models;

use App\Domains\Liabilities\Enums\PawnRedemptionStatus;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $liability_id
 * @property string $lender_name
 * @property string|null $branch_name
 * @property string $ticket_number
 * @property Carbon $pawn_date
 * @property Carbon|null $renewal_due_date
 * @property Carbon $maturity_date
 * @property string $total_gross_weight_grams
 * @property string $total_net_gold_weight_grams
 * @property string|null $assessed_gold_value
 * @property int $minimum_interest_days
 * @property PawnRedemptionStatus $redemption_status
 * @property Carbon|null $redeemed_at
 * @property string|null $receipt_reference
 * @property int|null $linked_asset_id
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Liability $liability
 * @property-read Collection<int, PawnItem> $items
 * @property-read Collection<int, PawnRenewal> $renewals
 */
class PawnPledge extends Model
{
    use BelongsToUser;

    protected $table = 'pawn_pledges';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'liability_id',
        'lender_name',
        'branch_name',
        'ticket_number',
        'pawn_date',
        'renewal_due_date',
        'maturity_date',
        'total_gross_weight_grams',
        'total_net_gold_weight_grams',
        'assessed_gold_value',
        'minimum_interest_days',
        'redemption_status',
        'redeemed_at',
        'receipt_reference',
        'linked_asset_id',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'pawn_date' => 'date',
            'renewal_due_date' => 'date',
            'maturity_date' => 'date',
            'redeemed_at' => 'date',
            'minimum_interest_days' => 'integer',
            'redemption_status' => PawnRedemptionStatus::class,
        ];
    }

    /** @return BelongsTo<Liability, $this> */
    public function liability(): BelongsTo
    {
        return $this->belongsTo(Liability::class, 'liability_id');
    }

    /** @return HasMany<PawnItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PawnItem::class, 'pawn_pledge_id');
    }

    /** @return HasMany<PawnRenewal, $this> */
    public function renewals(): HasMany
    {
        return $this->hasMany(PawnRenewal::class, 'pawn_pledge_id');
    }
}
