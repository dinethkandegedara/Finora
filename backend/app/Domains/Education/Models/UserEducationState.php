<?php

declare(strict_types=1);

namespace App\Domains\Education\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property array<string, mixed>|null $onboarding_checklist_json
 * @property array<string, mixed>|null $completed_tours_json
 * @property list<string>|null $dismissed_tips_json
 * @property array<string, mixed>|null $help_preferences_json
 */
class UserEducationState extends Model
{
    use BelongsToUser;

    protected $table = 'user_education_states';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'onboarding_checklist_json',
        'completed_tours_json',
        'dismissed_tips_json',
        'help_preferences_json',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function defaultChecklist(): array
    {
        return [
            'dismissed' => false,
            'steps' => [
                'first_account' => false,
                'income_source' => false,
                'first_transaction' => false,
                'monthly_budget' => false,
                'debt_or_goal' => false,
                'dashboard_tour' => false,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultTours(): array
    {
        return [
            'completed' => [],
            'skipped' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultHelpPreferences(): array
    {
        return [
            'show_info_tips' => true,
            'auto_suggest_tours' => false,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'onboarding_checklist_json' => 'array',
            'completed_tours_json' => 'array',
            'dismissed_tips_json' => 'array',
            'help_preferences_json' => 'array',
        ];
    }
}
