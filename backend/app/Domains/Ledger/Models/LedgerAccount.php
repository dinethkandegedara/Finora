<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Models;

use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $user_id
 * @property string $code
 * @property string $name
 * @property LedgerAccountType $account_type
 * @property NormalBalance $normal_balance
 * @property string $currency_code
 * @property string|null $system_key
 * @property bool $is_system
 * @property bool $is_active
 */
class LedgerAccount extends Model
{
    use BelongsToUser;

    protected $table = 'ledger_accounts';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'code',
        'name',
        'account_type',
        'normal_balance',
        'currency_code',
        'system_key',
        'is_system',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'account_type' => LedgerAccountType::class,
            'normal_balance' => NormalBalance::class,
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(static function (self $account): void {
            if (! isset($account->attributes['normal_balance'])) {
                $account->normal_balance = $account->account_type->normalBalance();
            }
        });

        static::deleting(static function (self $account): void {
            if ($account->is_system) {
                throw new LogicException('System ledger accounts cannot be deleted.');
            }
        });
    }
}
