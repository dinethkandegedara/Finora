<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Models;

use App\Domains\Accounts\Enums\ReconciliationStatus;
use App\Domains\Ledger\Models\JournalEntry;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $financial_account_id
 * @property Carbon $statement_date
 * @property string $statement_balance
 * @property string $starting_cleared_balance
 * @property string $cleared_balance
 * @property string $discrepancy
 * @property ReconciliationStatus $status
 * @property int|null $adjustment_journal_entry_id
 * @property string|null $notes
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read FinancialAccount $financialAccount
 * @property-read Collection<int, AccountReconciliationItem> $items
 * @property-read JournalEntry|null $adjustmentJournalEntry
 */
class AccountReconciliation extends Model
{
    use BelongsToUser;

    protected $table = 'account_reconciliations';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'financial_account_id',
        'statement_date',
        'statement_balance',
        'starting_cleared_balance',
        'cleared_balance',
        'discrepancy',
        'status',
        'adjustment_journal_entry_id',
        'notes',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statement_date' => 'date',
            'status' => ReconciliationStatus::class,
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<FinancialAccount, $this>
     */
    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    /**
     * @return HasMany<AccountReconciliationItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(AccountReconciliationItem::class, 'reconciliation_id');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function adjustmentJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'adjustment_journal_entry_id');
    }
}
