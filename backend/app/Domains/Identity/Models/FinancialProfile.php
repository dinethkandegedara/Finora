<?php

declare(strict_types=1);

namespace App\Domains\Identity\Models;

use App\Domains\Reference\Models\Currency;
use App\Shared\Traits\BelongsToUser;
use Database\Factories\FinancialProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $base_currency_code
 * @property int $financial_year_start_month
 * @property int $financial_year_start_day
 * @property string $experience_mode
 * @property string $default_rounding_mode
 */
class FinancialProfile extends Model
{
    use BelongsToUser;

    /** @use HasFactory<FinancialProfileFactory> */
    use HasFactory;

    protected $table = 'financial_profiles';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'base_currency_code',
        'financial_year_start_month',
        'financial_year_start_day',
        'experience_mode',
        'default_rounding_mode',
    ];

    protected static function newFactory(): FinancialProfileFactory
    {
        return FinancialProfileFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'financial_year_start_month' => 'integer',
            'financial_year_start_day' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Currency, $this>
     */
    public function baseCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'base_currency_code', 'code');
    }
}
