<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Identity\Models\FinancialProfile;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinancialProfile>
 */
class FinancialProfileFactory extends Factory
{
    protected $model = FinancialProfile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'base_currency_code' => 'USD',
            'financial_year_start_month' => 1,
            'financial_year_start_day' => 1,
            'experience_mode' => 'essential',
            'default_rounding_mode' => 'HALF_UP',
        ];
    }
}
