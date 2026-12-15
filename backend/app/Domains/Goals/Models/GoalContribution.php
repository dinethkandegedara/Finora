<?php

declare(strict_types=1);

namespace App\Domains\Goals\Models;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Goals\Enums\GoalContributionType;
use App\Domains\Transactions\Models\Transaction;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $financial_goal_id
 * @property int|null $financial_account_id
 * @property int|null $linked_transaction_id
 * @property GoalContributionType $contribution_type
 * @property string $amount
 * @property string $contribution_date
 * @property string|null $notes
 */
final class GoalContribution extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'financial_goal_id',
        'financial_account_id',
        'linked_transaction_id',
        'contribution_type',
        'amount',
        'contribution_date',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contribution_type' => GoalContributionType::class,
        ];
    }

    /**
     * @return BelongsTo<FinancialGoal, $this>
     */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(FinancialGoal::class, 'financial_goal_id');
    }

    /**
     * @return BelongsTo<FinancialAccount, $this>
     */
    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function linkedTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'linked_transaction_id');
    }
}
