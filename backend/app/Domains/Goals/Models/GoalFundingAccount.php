<?php

declare(strict_types=1);

namespace App\Domains\Goals\Models;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $financial_goal_id
 * @property int $financial_account_id
 * @property string $earmarked_amount
 */
final class GoalFundingAccount extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'financial_goal_id',
        'financial_account_id',
        'earmarked_amount',
    ];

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
}
