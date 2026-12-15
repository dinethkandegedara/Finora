<?php

declare(strict_types=1);

namespace App\Domains\Planning\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string|null $description
 * @property int $horizon_days
 */
final class FinancialScenario extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'name',
        'description',
        'horizon_days',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'horizon_days' => 'integer',
        ];
    }

    /**
     * @return HasMany<ScenarioAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(ScenarioAdjustment::class, 'financial_scenario_id')
            ->orderBy('effective_date');
    }
}
