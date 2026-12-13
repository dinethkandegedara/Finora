<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserSetting>
 */
class UserSettingFactory extends Factory
{
    protected $model = UserSetting::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'locale' => 'en',
            'timezone' => 'UTC',
            'date_format' => 'Y-m-d',
            'theme_preference' => 'theme1',
            'privacy_blur_default' => false,
            'ai_insights_enabled' => false,
        ];
    }
}
