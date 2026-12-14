<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Models;

use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Models\Transaction;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $shared_expense_split_id
 * @property int $transaction_id
 * @property Carbon $received_date
 * @property string $amount
 * @property string $base_amount
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ExpenseReimbursement extends Model
{
    use BelongsToUser;

    protected $table = 'expense_reimbursements';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'shared_expense_split_id',
        'transaction_id',
        'received_date',
        'amount',
        'base_amount',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'received_date' => 'date',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<SharedExpenseSplit, $this> */
    public function split(): BelongsTo
    {
        return $this->belongsTo(SharedExpenseSplit::class, 'shared_expense_split_id');
    }

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }
}
