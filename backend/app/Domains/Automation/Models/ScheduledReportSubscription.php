<?php

declare(strict_types=1);

namespace App\Domains\Automation\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class ScheduledReportSubscription extends Model
{
    use BelongsToUser;

    protected $table = 'scheduled_report_subscriptions';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'name',
        'report_type',
        'cadence',
        'format',
        'is_active',
        'next_run_at',
        'last_sent_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'next_run_at' => 'datetime',
            'last_sent_at' => 'datetime',
        ];
    }
}
