<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Models;

use App\Domains\Expenses\Enums\ExpenseNature;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Models\Transaction;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $transaction_id
 * @property int|null $merchant_id
 * @property ExpenseNature $expense_nature
 * @property bool $is_essential
 * @property bool $is_business_activity
 * @property bool $is_tax_relevant
 * @property bool $is_reimbursable
 * @property string $personal_share_amount
 * @property string $reimbursable_share_amount
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Transaction $transaction
 * @property-read Merchant|null $merchant
 */
class ExpenseDetail extends Model
{
    use BelongsToUser;

    protected $table = 'expense_details';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'transaction_id',
        'merchant_id',
        'expense_nature',
        'is_essential',
        'is_business_activity',
        'is_tax_relevant',
        'is_reimbursable',
        'personal_share_amount',
        'reimbursable_share_amount',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expense_nature' => ExpenseNature::class,
            'is_essential' => 'boolean',
            'is_business_activity' => 'boolean',
            'is_tax_relevant' => 'boolean',
            'is_reimbursable' => 'boolean',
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

    /** @return BelongsTo<Merchant, $this> */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class, 'merchant_id');
    }
}
