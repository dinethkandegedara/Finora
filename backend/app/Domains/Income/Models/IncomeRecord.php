<?php

declare(strict_types=1);

namespace App\Domains\Income\Models;

use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Models\Transaction;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $income_source_id
 * @property int $transaction_id
 * @property int|null $expected_income_id
 * @property Carbon $received_date
 * @property Carbon|null $pay_period_start
 * @property Carbon|null $pay_period_end
 * @property string $currency_code
 * @property string $gross_amount
 * @property string $total_deductions_amount
 * @property string $net_amount
 * @property string $base_gross_amount
 * @property string $base_net_amount
 * @property string|null $reference_number
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read IncomeSource $incomeSource
 * @property-read Transaction $transaction
 * @property-read Collection<int, IncomeDeduction> $deductions
 */
class IncomeRecord extends Model
{
    use BelongsToUser;

    protected $table = 'income_records';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'income_source_id',
        'transaction_id',
        'expected_income_id',
        'received_date',
        'pay_period_start',
        'pay_period_end',
        'currency_code',
        'gross_amount',
        'total_deductions_amount',
        'net_amount',
        'base_gross_amount',
        'base_net_amount',
        'reference_number',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_date' => 'date',
            'pay_period_start' => 'date',
            'pay_period_end' => 'date',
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
     * @return BelongsTo<IncomeSource, $this>
     */
    public function incomeSource(): BelongsTo
    {
        return $this->belongsTo(IncomeSource::class, 'income_source_id');
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }

    /**
     * @return HasMany<IncomeDeduction, $this>
     */
    public function deductions(): HasMany
    {
        return $this->hasMany(IncomeDeduction::class, 'income_record_id');
    }
}
