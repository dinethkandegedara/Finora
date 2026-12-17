<?php

declare(strict_types=1);

namespace App\Domains\Education\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEducationStateRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    public const ALLOWED_CHECKLIST_STEPS = [
        'first_account',
        'income_source',
        'first_transaction',
        'monthly_budget',
        'debt_or_goal',
        'dashboard_tour',
    ];

    /**
     * @var list<string>
     */
    public const ALLOWED_TOUR_IDS = [
        'dashboard',
        'transactions',
        'budgets',
        'liabilities',
        'calendar',
        'reports',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['prohibited'],
            'onboarding_checklist' => ['sometimes', 'array'],
            'onboarding_checklist.dismissed' => ['sometimes', 'boolean'],
            'onboarding_checklist.steps' => ['sometimes', 'array'],
            'onboarding_checklist.steps.first_account' => ['sometimes', 'boolean'],
            'onboarding_checklist.steps.income_source' => ['sometimes', 'boolean'],
            'onboarding_checklist.steps.first_transaction' => ['sometimes', 'boolean'],
            'onboarding_checklist.steps.monthly_budget' => ['sometimes', 'boolean'],
            'onboarding_checklist.steps.debt_or_goal' => ['sometimes', 'boolean'],
            'onboarding_checklist.steps.dashboard_tour' => ['sometimes', 'boolean'],
            'complete_tour' => ['sometimes', 'string', Rule::in(self::ALLOWED_TOUR_IDS)],
            'skip_tour' => ['sometimes', 'string', Rule::in(self::ALLOWED_TOUR_IDS)],
            'dismiss_tip' => ['sometimes', 'string', 'min:2', 'max:64', 'regex:/^[a-z0-9._-]+$/'],
            'dismissed_tips' => ['sometimes', 'array', 'max:100'],
            'dismissed_tips.*' => ['string', 'min:2', 'max:64', 'regex:/^[a-z0-9._-]+$/'],
            'help_preferences' => ['sometimes', 'array'],
            'help_preferences.show_info_tips' => ['sometimes', 'boolean'],
            'help_preferences.auto_suggest_tours' => ['sometimes', 'boolean'],
        ];
    }
}
