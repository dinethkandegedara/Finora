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
 * @property string $recorded_date
 * @property string $odometer_km
 * @property string|null $notes
 */
final class OdometerLog extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'vehicle_id',
        'recorded_date',
        'odometer_km',
        'notes',
    ];

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }
}
