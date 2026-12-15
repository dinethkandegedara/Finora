<?php

declare(strict_types=1);

namespace App\Domains\Planning\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $financial_scenario_id
 * @property string $title
 * @property string $direction
 * @property string $amount
 * @property string $frequency
 * @property string $effective_date
 */
final class ScenarioAdjustment extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'financial_scenario_id',
        'title',
        'direction',
        'amount',
        'frequency',
        'effective_date',
    ];

    /**
     * @return BelongsTo<FinancialScenario, $this>
     */
    public function scenario(): BelongsTo
    {
        return $this->belongsTo(FinancialScenario::class, 'financial_scenario_id');
    }
}
