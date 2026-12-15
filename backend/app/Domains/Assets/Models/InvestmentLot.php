<?php

declare(strict_types=1);

namespace App\Domains\Assets\Models;

use App\Domains\Transactions\Models\Transaction;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $investment_holding_id
 * @property int|null $transaction_id
 * @property Carbon $lot_date
 * @property string $quantity
 * @property string $remaining_quantity
 * @property string $unit_cost
 * @property string $fees_amount
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class InvestmentLot extends Model
{
    use BelongsToUser;

    protected $table = 'investment_lots';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'investment_holding_id',
        'transaction_id',
        'lot_date',
        'quantity',
        'remaining_quantity',
        'unit_cost',
        'fees_amount',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'lot_date' => 'date',
        ];
    }

    /** @return BelongsTo<InvestmentHolding, $this> */
    public function holding(): BelongsTo
    {
        return $this->belongsTo(InvestmentHolding::class, 'investment_holding_id');
    }

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }
}
