<?php

declare(strict_types=1);

namespace App\Domains\Assets\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property Carbon $snapshot_date
 * @property string $base_currency_code
 * @property string $liquid_accounts_base
 * @property string $investments_base
 * @property string $physical_assets_base
 * @property string $receivables_base
 * @property string $total_assets_base
 * @property string $total_liabilities_base
 * @property string $net_worth_base
 * @property string $liquid_net_worth_base
 * @property array<string, mixed>|null $breakdown_json
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class NetWorthSnapshot extends Model
{
    use BelongsToUser;

    protected $table = 'net_worth_snapshots';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'snapshot_date',
        'base_currency_code',
        'liquid_accounts_base',
        'investments_base',
        'physical_assets_base',
        'receivables_base',
        'total_assets_base',
        'total_liabilities_base',
        'net_worth_base',
        'liquid_net_worth_base',
        'breakdown_json',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date',
            'breakdown_json' => 'array',
        ];
    }
}
