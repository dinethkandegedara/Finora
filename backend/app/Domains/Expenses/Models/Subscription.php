<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Models;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Categories\Models\Category;
use App\Domains\Expenses\Enums\SubscriptionBillingCycle;
use App\Domains\Expenses\Enums\SubscriptionStatus;
use App\Domains\Identity\Models\User;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property int|null $merchant_id
 * @property int $category_id
 * @property int|null $financial_account_id
 * @property SubscriptionBillingCycle $billing_cycle
 * @property string $amount
 * @property string|null $previous_amount
 * @property string $currency_code
 * @property Carbon $start_date
 * @property Carbon $next_billing_date
 * @property Carbon|null $trial_ends_at
 * @property int $cancel_reminder_days
 * @property SubscriptionStatus $status
 * @property bool $auto_renew
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Category $category
 * @property-read FinancialAccount|null $financialAccount
 * @property-read Merchant|null $merchant
 */
class Subscription extends Model
{
    use BelongsToUser;

    protected $table = 'subscriptions';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'name',
        'merchant_id',
        'category_id',
        'financial_account_id',
        'billing_cycle',
        'amount',
        'previous_amount',
        'currency_code',
        'start_date',
        'next_billing_date',
        'trial_ends_at',
        'cancel_reminder_days',
        'status',
        'auto_renew',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'billing_cycle' => SubscriptionBillingCycle::class,
            'status' => SubscriptionStatus::class,
            'start_date' => 'date',
            'next_billing_date' => 'date',
            'trial_ends_at' => 'date',
            'cancel_reminder_days' => 'integer',
            'auto_renew' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Merchant, $this> */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class, 'merchant_id');
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /** @return BelongsTo<FinancialAccount, $this> */
    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }
}
