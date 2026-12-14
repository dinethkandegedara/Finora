<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Models\DebtReceivable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DebtReceivable>
 */
class DebtReceivableFactory extends Factory
{
    protected $model = DebtReceivable::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'counterparty_name' => 'Friend',
            'currency_code' => 'USD',
            'principal_lent' => '500.0000',
            'principal_outstanding' => '500.0000',
            'lent_date' => '2026-01-01',
        ];
    }
}
