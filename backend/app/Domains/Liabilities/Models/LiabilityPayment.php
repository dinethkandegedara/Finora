<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Models;

use App\Domains\Liabilities\Enums\PaymentType;
use App\Domains\Transactions\Models\Transaction;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $liability_id
 * @property int $transaction_id
 * @property int|null $liability_schedule_id
 * @property Carbon $payment_date
 * @property PaymentType $payment_type
 * @property string $total_paid
 * @property string $principal_component
 * @property string $interest_component
 * @property string $fee_component
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class LiabilityPayment extends Model
{
    use BelongsToUser;

    protected $table = 'liability_payments';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'liability_id',
        'transaction_id',
        'liability_schedule_id',
        'payment_date',
        'payment_type',
        'total_paid',
        'principal_component',
        'interest_component',
        'fee_component',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'payment_type' => PaymentType::class,
        ];
    }

    /** @return BelongsTo<Liability, $this> */
    public function liability(): BelongsTo
    {
        return $this->belongsTo(Liability::class, 'liability_id');
    }

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }

    /** @return BelongsTo<LiabilitySchedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(LiabilitySchedule::class, 'liability_schedule_id');
    }
}
