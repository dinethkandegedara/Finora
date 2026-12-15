<?php

declare(strict_types=1);

namespace App\Domains\Activities\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $vehicle_id
 * @property string $component_type
 * @property string|null $interval_km
 * @property int|null $interval_months
 * @property string $estimated_replacement_cost
 * @property string $last_serviced_km
 * @property string|null $last_serviced_date
 */
final class VehicleComponentRule extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'vehicle_id',
        'component_type',
        'interval_km',
        'interval_months',
        'estimated_replacement_cost',
        'last_serviced_km',
        'last_serviced_date',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'interval_months' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }
}
