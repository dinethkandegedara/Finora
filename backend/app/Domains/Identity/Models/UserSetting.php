<?php

declare(strict_types=1);

namespace App\Domains\Identity\Models;

use App\Shared\Traits\BelongsToUser;
use Database\Factories\UserSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $locale
 * @property string $timezone
 * @property string $date_format
 * @property string $theme_preference
 * @property bool $privacy_blur_default
 * @property bool $ai_insights_enabled
 */
class UserSetting extends Model
{
    use BelongsToUser;

    /** @use HasFactory<UserSettingFactory> */
    use HasFactory;

    protected $table = 'user_settings';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'locale',
        'timezone',
        'date_format',
        'theme_preference',
        'privacy_blur_default',
        'ai_insights_enabled',
    ];

    protected static function newFactory(): UserSettingFactory
    {
        return UserSettingFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'privacy_blur_default' => 'boolean',
            'ai_insights_enabled' => 'boolean',
        ];
    }
}
