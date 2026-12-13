<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Identity\Models\OnboardingProgress;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OnboardingProgress>
 */
class OnboardingProgressFactory extends Factory
{
    protected $model = OnboardingProgress::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'current_step' => 'welcome_profile',
            'completed_steps' => [],
            'is_completed' => false,
            'completed_at' => null,
        ];
    }
}
