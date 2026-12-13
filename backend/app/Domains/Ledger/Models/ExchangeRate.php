<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $from_currency_code
 * @property string $to_currency_code
 * @property string $rate
 * @property string $rate_date
 * @property string $source
 */
class ExchangeRate extends Model
{
    protected $table = 'exchange_rates';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'from_currency_code',
        'to_currency_code',
        'rate',
        'rate_date',
        'source',
    ];
}
