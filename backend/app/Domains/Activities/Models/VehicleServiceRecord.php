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
 * @property string $service_type
 * @property string $service_date
 * @property string|null $odometer_km
 * @property string $cost_amount
 * @property string|null $service_provider
 * @property int|null $linked_transaction_id
 * @property string|null $notes
 */
final class VehicleServiceRecord extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'vehicle_id',
        'service_type',
        'service_date',
        'odometer_km',
        'cost_amount',
        'service_provider',
        'linked_transaction_id',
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
