<?php

declare(strict_types=1);

namespace App\Domains\Automation\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class AutomationExecutionLog extends Model
{
    use BelongsToUser;

    public const UPDATED_AT = null;

    protected $table = 'automation_execution_logs';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'automation_rule_id',
        'transaction_id',
        'status',
        'applied_actions_json',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'applied_actions_json' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
