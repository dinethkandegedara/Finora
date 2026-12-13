<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Models;

use App\Domains\Ledger\Models\JournalLine;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $reconciliation_id
 * @property int $journal_line_id
 * @property bool $is_cleared
 * @property Carbon|null $cleared_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read AccountReconciliation $reconciliation
 * @property-read JournalLine $journalLine
 */
class AccountReconciliationItem extends Model
{
    use BelongsToUser;

    protected $table = 'account_reconciliation_items';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'reconciliation_id',
        'journal_line_id',
        'is_cleared',
        'cleared_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_cleared' => 'boolean',
            'cleared_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AccountReconciliation, $this>
     */
    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(AccountReconciliation::class, 'reconciliation_id');
    }

    /**
     * @return BelongsTo<JournalLine, $this>
     */
    public function journalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class, 'journal_line_id');
    }
}
