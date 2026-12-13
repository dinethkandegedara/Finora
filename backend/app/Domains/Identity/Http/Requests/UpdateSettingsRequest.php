<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    public const ALLOWED_THEMES = [
        'theme1',
        'theme2',
        'theme3',
        'theme4',
        'theme5',
        'theme6',
        'theme7',
        'theme8',
        'theme9',
        'theme10',
        'theme11',
        'theme12',
        'theme13',
        'theme14',
        'theme15',
        'theme-light',
        'custom',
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
            'locale' => ['sometimes', 'string', 'min:2', 'max:16'],
            'timezone' => ['sometimes', 'string', 'timezone:all'],
            'date_format' => ['sometimes', 'string', Rule::in(['Y-m-d', 'd/m/Y', 'm/d/Y', 'd M Y'])],
            'theme_preference' => ['sometimes', 'string', Rule::in(self::ALLOWED_THEMES)],
            'privacy_blur_default' => ['sometimes', 'boolean'],
            'ai_insights_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
