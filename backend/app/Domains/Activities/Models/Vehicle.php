<?php

declare(strict_types=1);

namespace App\Domains\Activities\Models;

use App\Domains\Assets\Models\Asset;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $linked_asset_id
 * @property string $name
 * @property string $vehicle_type
 * @property string|null $registration_number
 * @property string|null $make_model
 * @property int|null $year
 * @property string $currency_code
 * @property string $current_odometer_km
 * @property string $fuel_type
 */
final class Vehicle extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'linked_asset_id',
        'name',
        'vehicle_type',
        'registration_number',
        'make_model',
        'year',
        'currency_code',
        'current_odometer_km',
        'fuel_type',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function linkedAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'linked_asset_id');
    }

    /**
     * @return HasMany<OdometerLog, $this>
     */
    public function odometerLogs(): HasMany
    {
        return $this->hasMany(OdometerLog::class, 'vehicle_id')->orderByDesc('recorded_date')->orderByDesc('id');
    }

    /**
     * @return HasMany<FuelLog, $this>
     */
    public function fuelLogs(): HasMany
    {
        return $this->hasMany(FuelLog::class, 'vehicle_id')->orderByDesc('fill_date')->orderByDesc('id');
    }

    /**
     * @return HasMany<VehicleServiceRecord, $this>
     */
    public function serviceRecords(): HasMany
    {
        return $this->hasMany(VehicleServiceRecord::class, 'vehicle_id')->orderByDesc('service_date')->orderByDesc('id');
    }

    /**
     * @return HasMany<VehicleComponentRule, $this>
     */
    public function componentRules(): HasMany
    {
        return $this->hasMany(VehicleComponentRule::class, 'vehicle_id')->orderBy('component_type');
    }
}
