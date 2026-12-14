<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Models;

use App\Domains\Liabilities\Enums\ReceivableInterestConvention;
use App\Domains\Liabilities\Enums\ReceivableStatus;
use App\Shared\Traits\BelongsToUser;
use Database\Factories\DebtReceivableFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $counterparty_name
 * @property string|null $counterparty_contact
 * @property string $currency_code
 * @property string $principal_lent
 * @property string $principal_outstanding
 * @property string $interest_rate
 * @property ReceivableInterestConvention $interest_convention
 * @property Carbon $lent_date
 * @property Carbon|null $due_date
 * @property ReceivableStatus $status
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class DebtReceivable extends Model
{
    use BelongsToUser;

    /** @use HasFactory<DebtReceivableFactory> */
    use HasFactory;

    protected $table = 'debt_receivables';

    protected static function newFactory(): DebtReceivableFactory
    {
        return DebtReceivableFactory::new();
    }

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'counterparty_name',
        'counterparty_contact',
        'currency_code',
        'principal_lent',
        'principal_outstanding',
        'interest_rate',
        'interest_convention',
        'lent_date',
        'due_date',
        'status',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'interest_convention' => ReceivableInterestConvention::class,
            'status' => ReceivableStatus::class,
            'lent_date' => 'date',
            'due_date' => 'date',
        ];
    }
}
