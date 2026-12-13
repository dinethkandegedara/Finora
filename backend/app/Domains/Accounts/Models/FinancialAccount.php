<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Models;

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Categories\Traits\HasTags;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Reference\Models\Currency;
use App\Shared\Traits\BelongsToUser;
use Database\Factories\FinancialAccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $ledger_account_id
 * @property string $name
 * @property AccountType $account_type
 * @property string $currency_code
 * @property string|null $institution_name
 * @property string|null $account_number_masked
 * @property string $opening_balance
 * @property string $opening_balance_date
 * @property string $current_balance
 * @property bool $include_in_net_worth
 * @property bool $include_in_budget_pool
 * @property bool $is_liquid
 * @property array<string, mixed>|null $metadata
 * @property string|null $color_token
 * @property string|null $icon_key
 * @property int $sort_order
 * @property bool $is_archived
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read LedgerAccount $ledgerAccount
 * @property-read Currency|null $currency
 */
class FinancialAccount extends Model
{
    use BelongsToUser;

    /** @use HasFactory<FinancialAccountFactory> */
    use HasFactory;

    use HasTags;

    protected $table = 'financial_accounts';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'ledger_account_id',
        'name',
        'account_type',
        'currency_code',
        'institution_name',
        'account_number_masked',
        'opening_balance',
        'opening_balance_date',
        'current_balance',
        'include_in_net_worth',
        'include_in_budget_pool',
        'is_liquid',
        'metadata',
        'color_token',
        'icon_key',
        'sort_order',
        'is_archived',
        'archived_at',
    ];

    protected static function newFactory(): FinancialAccountFactory
    {
        return FinancialAccountFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'account_type' => AccountType::class,
            'include_in_net_worth' => 'boolean',
            'include_in_budget_pool' => 'boolean',
            'is_liquid' => 'boolean',
            'metadata' => 'array',
            'sort_order' => 'integer',
            'is_archived' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    /**
     * @return BelongsTo<Currency, $this>
     */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }
}
