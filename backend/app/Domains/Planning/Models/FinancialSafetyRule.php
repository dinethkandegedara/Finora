<?php

declare(strict_types=1);

namespace App\Domains\Planning\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $min_liquid_balance_base
 * @property int $warning_buffer_days
 * @property string $max_debt_to_income_percent
 * @property int $min_emergency_months
 */
final class FinancialSafetyRule extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'min_liquid_balance_base',
        'warning_buffer_days',
        'max_debt_to_income_percent',
        'min_emergency_months',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'warning_buffer_days' => 'integer',
            'min_emergency_months' => 'integer',
        ];
    }
}
