<?php

declare(strict_types=1);

namespace App\Domains\Categories\Http\Requests;

use App\Domains\Categories\Enums\CategoryDomainType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100'],
            'domain_type' => ['required', 'string', Rule::in(array_map(fn (CategoryDomainType $t): string => $t->value, CategoryDomainType::cases()))],
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('user_id', $userId)],
            'icon_key' => ['nullable', 'string', 'max:64'],
            'color_token' => ['nullable', 'string', 'max:32'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
