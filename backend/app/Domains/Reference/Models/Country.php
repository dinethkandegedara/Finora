<?php

declare(strict_types=1);

namespace App\Domains\Reference\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $code
 * @property string $name
 * @property string|null $default_currency_code
 * @property int $default_fy_start_month
 * @property int $default_fy_start_day
 * @property string $default_locale
 * @property string $default_timezone
 * @property bool $is_active
 */
class Country extends Model
{
    protected $table = 'countries';

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'default_currency_code',
        'default_fy_start_month',
        'default_fy_start_day',
        'default_locale',
        'default_timezone',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_fy_start_month' => 'integer',
            'default_fy_start_day' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return BelongsTo<Currency, $this>
     */
    public function defaultCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'default_currency_code', 'code');
    }
}
