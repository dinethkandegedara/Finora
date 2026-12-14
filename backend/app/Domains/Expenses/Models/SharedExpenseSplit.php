<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Models;

use App\Domains\Expenses\Enums\SharedSplitStatus;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Models\Transaction;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $transaction_id
 * @property string $participant_name
 * @property string|null $participant_contact
 * @property string $share_amount
 * @property string $reimbursed_amount
 * @property string $base_share_amount
 * @property SharedSplitStatus $status
 * @property Carbon|null $due_date
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Transaction $transaction
 */
class SharedExpenseSplit extends Model
{
    use BelongsToUser;

    protected $table = 'shared_expense_splits';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'transaction_id',
        'participant_name',
        'participant_contact',
        'share_amount',
        'reimbursed_amount',
        'base_share_amount',
        'status',
        'due_date',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => SharedSplitStatus::class,
            'due_date' => 'date',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }

    /** @return HasMany<ExpenseReimbursement, $this> */
    public function reimbursements(): HasMany
    {
        return $this->hasMany(ExpenseReimbursement::class, 'shared_expense_split_id');
    }
}
