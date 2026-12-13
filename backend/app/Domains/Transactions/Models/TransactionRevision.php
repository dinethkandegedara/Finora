<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Immutable audit snapshot of every transaction create/update/void action.
 *
 * @property int $id
 * @property int $user_id
 * @property int $transaction_id
 * @property int $revision_number
 * @property string $action
 * @property int|null $previous_journal_entry_id
 * @property int|null $new_journal_entry_id
 * @property array<string, mixed>|null $snapshot_before
 * @property array<string, mixed> $snapshot_after
 * @property string|null $change_reason
 * @property Carbon $created_at
 * @property-read Transaction $transaction
 */
class TransactionRevision extends Model
{
    use BelongsToUser;

    protected $table = 'transaction_revisions';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'transaction_id',
        'revision_number',
        'action',
        'previous_journal_entry_id',
        'new_journal_entry_id',
        'snapshot_before',
        'snapshot_after',
        'change_reason',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'revision_number' => 'integer',
            'snapshot_before' => 'array',
            'snapshot_after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $options
     */
    public function update(array $attributes = [], array $options = []): bool
    {
        throw new LogicException('Transaction revisions are immutable and cannot be updated.');
    }

    public function delete(): ?bool
    {
        throw new LogicException('Transaction revisions are immutable and cannot be deleted.');
    }
}
