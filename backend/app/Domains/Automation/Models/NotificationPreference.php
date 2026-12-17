<?php

declare(strict_types=1);

namespace App\Domains\Automation\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class NotificationPreference extends Model
{
    use BelongsToUser;

    protected $table = 'notification_preferences';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'alert_type',
        'in_app_enabled',
        'email_enabled',
        'quiet_hours_start',
        'quiet_hours_end',
        'threshold_json',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'in_app_enabled' => 'boolean',
            'email_enabled' => 'boolean',
            'threshold_json' => 'array',
        ];
    }
}
