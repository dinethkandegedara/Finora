<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $ledger_account_id
 * @property string $period_month
 * @property string $debit_native_total
 * @property string $credit_native_total
 * @property string $debit_base_total
 * @property string $credit_base_total
 * @property string $closing_native_balance
 * @property string $closing_base_balance
 */
class LedgerBalanceSnapshot extends Model
{
    use BelongsToUser;

    protected $table = 'ledger_balance_snapshots';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'ledger_account_id',
        'period_month',
        'debit_native_total',
        'credit_native_total',
        'debit_base_total',
        'credit_base_total',
        'closing_native_balance',
        'closing_base_balance',
    ];

    /**
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }
}
