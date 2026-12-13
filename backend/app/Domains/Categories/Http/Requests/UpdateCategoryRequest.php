<?php

declare(strict_types=1);

namespace App\Domains\Categories\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $userId = (int) $this->user()?->id;

        return [
            'name' => ['sometimes', 'string', 'max:100'],
            'domain_type' => ['sometimes', 'string'],
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('user_id', $userId)],
            'icon_key' => ['sometimes', 'string', 'max:64'],
            'color_token' => ['sometimes', 'string', 'max:32'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
