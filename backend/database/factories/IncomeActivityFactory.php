<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Activities\Enums\ActivityStatus;
use App\Domains\Activities\Enums\ActivityType;
use App\Domains\Activities\Models\IncomeActivity;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IncomeActivity>
 */
final class IncomeActivityFactory extends Factory
{
    protected $model = IncomeActivity::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'Uber Eats Delivery',
            'activity_type' => ActivityType::FoodDelivery,
            'currency_code' => 'USD',
            'status' => ActivityStatus::Active,
        ];
    }
}
