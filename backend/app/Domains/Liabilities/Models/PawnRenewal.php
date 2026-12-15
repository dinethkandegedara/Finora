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
 * @property int|null $liability_payment_id
 * @property Carbon $renewal_date
 * @property string $previous_ticket_number
 * @property string $new_ticket_number
 * @property Carbon $previous_maturity_date
 * @property Carbon $new_maturity_date
 * @property string $interest_paid
 * @property string $principal_reduced
 * @property string $renewal_fee_paid
 * @property string $new_principal_balance
 * @property string|null $receipt_reference
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class PawnRenewal extends Model
{
    use BelongsToUser;

    protected $table = 'pawn_renewals';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'pawn_pledge_id',
        'liability_payment_id',
        'renewal_date',
        'previous_ticket_number',
        'new_ticket_number',
        'previous_maturity_date',
        'new_maturity_date',
        'interest_paid',
        'principal_reduced',
        'renewal_fee_paid',
        'new_principal_balance',
        'receipt_reference',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'renewal_date' => 'date',
            'previous_maturity_date' => 'date',
            'new_maturity_date' => 'date',
        ];
    }

    /** @return BelongsTo<PawnPledge, $this> */
    public function pledge(): BelongsTo
    {
        return $this->belongsTo(PawnPledge::class, 'pawn_pledge_id');
    }

    /** @return BelongsTo<LiabilityPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(LiabilityPayment::class, 'liability_payment_id');
    }
}
