<?php

declare(strict_types=1);

namespace App\Domains\Identity\Models;

use App\Shared\Traits\BelongsToUser;
use Database\Factories\OnboardingProgressFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $current_step
 * @property list<string> $completed_steps
 * @property bool $is_completed
 * @property Carbon|null $completed_at
 */
class OnboardingProgress extends Model
{
    use BelongsToUser;

    /** @use HasFactory<OnboardingProgressFactory> */
    use HasFactory;

    protected $table = 'onboarding_progress';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'current_step',
        'completed_steps',
        'is_completed',
        'completed_at',
    ];

    protected static function newFactory(): OnboardingProgressFactory
    {
        return OnboardingProgressFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'completed_steps' => 'array',
            'is_completed' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }
}
