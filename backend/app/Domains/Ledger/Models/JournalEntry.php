<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Models;

use App\Domains\Ledger\Enums\JournalEntryStatus;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $user_id
 * @property string $entry_number
 * @property string $entry_date
 * @property string $description
 * @property string $source_type
 * @property int|null $source_id
 * @property JournalEntryStatus $status
 * @property int|null $reversal_of_entry_id
 * @property int|null $reversed_by_entry_id
 * @property Carbon $posted_at
 * @property Carbon $created_at
 * @property-read Collection<int, JournalLine> $lines
 */
class JournalEntry extends Model
{
    use BelongsToUser;

    protected $table = 'journal_entries';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'entry_number',
        'entry_date',
        'description',
        'source_type',
        'source_id',
        'status',
        'reversal_of_entry_id',
        'reversed_by_entry_id',
        'posted_at',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => JournalEntryStatus::class,
            'posted_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(static function (): never {
            throw new LogicException('JournalEntry records are immutable and cannot be deleted.');
        });

        static::updating(static function (self $entry): void {
            $dirtyKeys = array_keys($entry->getDirty());
            $allowed = ['status', 'reversed_by_entry_id', 'reversal_of_entry_id'];
            $disallowed = array_diff($dirtyKeys, $allowed);

            if ($disallowed !== []) {
                throw new LogicException(
                    'JournalEntry fields cannot be modified after posting (only reversal linkage/status is allowed).',
                );
            }

            if ($entry->getRawOriginal('status') === JournalEntryStatus::REVERSED->value) {
                throw new LogicException('A reversed JournalEntry cannot be modified further.');
            }
        });
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class, 'journal_entry_id')->orderBy('line_order');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_entry_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_by_entry_id');
    }
}
