<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Calendar\Enums\AutoPostMode;
use App\Domains\Calendar\Enums\ScheduleDirection;
use App\Domains\Calendar\Enums\ScheduleStatus;
use App\Domains\Calendar\Enums\ScheduleType;
use App\Domains\Calendar\Models\RecurringSchedule;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecurringSchedule>
 */
final class RecurringScheduleFactory extends Factory
{
    protected $model = RecurringSchedule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => 'Monthly Apartment Rent',
            'schedule_type' => ScheduleType::Rent,
            'direction' => ScheduleDirection::Outflow,
            'auto_post_mode' => AutoPostMode::ManualConfirm,
            'reminder_days_before' => 3,
            'status' => ScheduleStatus::Active,
            'notes' => null,
        ];
    }
}
