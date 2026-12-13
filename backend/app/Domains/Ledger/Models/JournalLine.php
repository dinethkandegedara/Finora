<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Strictly immutable double-entry ledger line.
 *
 * @property int $id
 * @property int $user_id
 * @property int $journal_entry_id
 * @property int $ledger_account_id
 * @property int $line_order
 * @property string $currency_code
 * @property string $debit_native_amount
 * @property string $credit_native_amount
 * @property string $fx_rate_to_base
 * @property string $debit_base_amount
 * @property string $credit_base_amount
 * @property string|null $memo
 * @property Carbon $created_at
 * @property-read JournalEntry $journalEntry
 * @property-read LedgerAccount $ledgerAccount
 */
class JournalLine extends Model
{
    use BelongsToUser;

    protected $table = 'journal_lines';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'journal_entry_id',
        'ledger_account_id',
        'line_order',
        'currency_code',
        'debit_native_amount',
        'credit_native_amount',
        'fx_rate_to_base',
        'debit_base_amount',
        'credit_base_amount',
        'memo',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'line_order' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('JournalLine records are strictly immutable and cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new LogicException('JournalLine records are strictly immutable and cannot be deleted.');
        });
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }
}
