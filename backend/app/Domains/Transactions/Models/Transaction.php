<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Models;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Categories\Models\Category;
use App\Domains\Categories\Traits\HasTags;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Shared\Traits\BelongsToUser;
use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $journal_entry_id
 * @property int $financial_account_id
 * @property int|null $counter_account_id
 * @property int|null $category_id
 * @property int|null $parent_transaction_id
 * @property TransactionType $transaction_type
 * @property TransactionStatus $status
 * @property Carbon $transaction_date
 * @property string $currency_code
 * @property string $amount
 * @property string $base_currency_code
 * @property string $fx_rate_to_base
 * @property string $base_amount
 * @property string|null $payee
 * @property string $description
 * @property string|null $notes
 * @property string|null $reference_number
 * @property bool $is_split
 * @property bool $is_reconciled
 * @property string|null $duplicate_fingerprint
 * @property int|null $import_batch_id
 * @property string|null $source_module
 * @property int|null $source_record_id
 * @property Carbon|null $voided_at
 * @property string|null $void_reason
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read JournalEntry $journalEntry
 * @property-read FinancialAccount $financialAccount
 * @property-read Category|null $category
 * @property-read Collection<int, TransactionSplit> $splits
 */
class Transaction extends Model
{
    use BelongsToUser;

    /** @use HasFactory<TransactionFactory> */
    use HasFactory;

    use HasTags;

    protected $table = 'transactions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'journal_entry_id',
        'financial_account_id',
        'counter_account_id',
        'category_id',
        'parent_transaction_id',
        'transaction_type',
        'status',
        'transaction_date',
        'currency_code',
        'amount',
        'base_currency_code',
        'fx_rate_to_base',
        'base_amount',
        'payee',
        'description',
        'notes',
        'reference_number',
        'is_split',
        'is_reconciled',
        'duplicate_fingerprint',
        'import_batch_id',
        'source_module',
        'source_record_id',
        'voided_at',
        'void_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transaction_type' => TransactionType::class,
            'status' => TransactionStatus::class,
            'transaction_date' => 'date',
            'is_split' => 'boolean',
            'is_reconciled' => 'boolean',
            'voided_at' => 'datetime',
        ];
    }

    protected static function newFactory(): TransactionFactory
    {
        return TransactionFactory::new();
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * @return BelongsTo<FinancialAccount, $this>
     */
    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    /**
     * @return BelongsTo<FinancialAccount, $this>
     */
    public function counterAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'counter_account_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * @return HasMany<TransactionSplit, $this>
     */
    public function splits(): HasMany
    {
        return $this->hasMany(TransactionSplit::class, 'transaction_id')->orderBy('sort_order');
    }

    /**
     * @return HasMany<TransactionRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(TransactionRevision::class, 'transaction_id')->orderBy('revision_number');
    }
}
