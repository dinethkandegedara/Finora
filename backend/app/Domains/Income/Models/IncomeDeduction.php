<?php

declare(strict_types=1);

namespace App\Domains\Income\Models;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Domains\Income\Enums\DeductionType;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $income_record_id
 * @property DeductionType $deduction_type
 * @property string $label
 * @property string $amount
 * @property string $base_amount
 * @property int|null $expense_category_id
 * @property int|null $destination_account_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class IncomeDeduction extends Model
{
    use BelongsToUser;

    protected $table = 'income_deductions';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'income_record_id',
        'deduction_type',
        'label',
        'amount',
        'base_amount',
        'expense_category_id',
        'destination_account_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deduction_type' => DeductionType::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<IncomeRecord, $this>
     */
    public function incomeRecord(): BelongsTo
    {
        return $this->belongsTo(IncomeRecord::class, 'income_record_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'expense_category_id');
    }

    /**
     * @return BelongsTo<FinancialAccount, $this>
     */
    public function destinationAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'destination_account_id');
    }
}
