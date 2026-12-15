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
 * @property string $fill_date
 * @property string $odometer_km
 * @property string $liters
 * @property string $total_cost
 * @property bool $is_full_tank
 * @property int|null $linked_transaction_id
 * @property string|null $notes
 */
final class FuelLog extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'vehicle_id',
        'fill_date',
        'odometer_km',
        'liters',
        'total_cost',
        'is_full_tank',
        'linked_transaction_id',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_full_tank' => 'boolean',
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
