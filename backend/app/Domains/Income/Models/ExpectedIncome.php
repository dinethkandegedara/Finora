<?php

declare(strict_types=1);

namespace App\Domains\Income\Models;

use App\Domains\Identity\Models\User;
use App\Domains\Income\Enums\ExpectedIncomeStatus;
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
 * @property string $title
 * @property Carbon $expected_date
 * @property string $currency_code
 * @property string $expected_gross_amount
 * @property string $expected_net_amount
 * @property string $received_net_amount
 * @property int $probability_percent
 * @property ExpectedIncomeStatus $status
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read IncomeSource $incomeSource
 * @property-read Collection<int, IncomeRecord> $incomeRecords
 */
class ExpectedIncome extends Model
{
    use BelongsToUser;

    protected $table = 'expected_incomes';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'income_source_id',
        'title',
        'expected_date',
        'currency_code',
        'expected_gross_amount',
        'expected_net_amount',
        'received_net_amount',
        'probability_percent',
        'status',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expected_date' => 'date',
            'probability_percent' => 'integer',
            'status' => ExpectedIncomeStatus::class,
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
     * @return HasMany<IncomeRecord, $this>
     */
    public function incomeRecords(): HasMany
    {
        return $this->hasMany(IncomeRecord::class, 'expected_income_id');
    }

    public function effectiveStatus(): ExpectedIncomeStatus
    {
        if (
            in_array($this->status, [ExpectedIncomeStatus::EXPECTED, ExpectedIncomeStatus::PARTIALLY_RECEIVED], true)
            && $this->expected_date->lt(Carbon::today())
        ) {
            return ExpectedIncomeStatus::OVERDUE;
        }

        return $this->status;
    }
}
