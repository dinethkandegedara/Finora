<?php

declare(strict_types=1);

namespace App\Domains\Automation\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property int $priority
 * @property bool $is_active
 * @property array<int, array<string, mixed>> $conditions_json
 * @property array<int, array<string, mixed>> $actions_json
 * @property int $execution_count
 * @property Carbon|null $last_executed_at
 */
class AutomationRule extends Model
{
    use BelongsToUser;

    protected $table = 'automation_rules';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'name',
        'priority',
        'is_active',
        'conditions_json',
        'actions_json',
        'execution_count',
        'last_executed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'is_active' => 'boolean',
            'conditions_json' => 'array',
            'actions_json' => 'array',
            'execution_count' => 'integer',
            'last_executed_at' => 'datetime',
        ];
    }

    /** @return HasMany<AutomationExecutionLog, $this> */
    public function executionLogs(): HasMany
    {
        return $this->hasMany(AutomationExecutionLog::class, 'automation_rule_id');
    }
}
