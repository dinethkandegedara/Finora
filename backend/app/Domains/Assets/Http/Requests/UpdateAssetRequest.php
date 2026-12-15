<?php

declare(strict_types=1);

namespace App\Domains\Assets\Http\Requests;

use App\Domains\Assets\Enums\DepreciationMethod;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'name' => ['sometimes', 'string', 'max:140'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('user_id', $user->id)],
            'ownership_percentage' => ['sometimes', 'numeric', 'gt:0', 'lte:100'],
            'depreciation_method' => ['sometimes', 'string', Rule::in(DepreciationMethod::values())],
            'useful_life_months' => ['nullable', 'integer', 'min:1', 'max:1200'],
            'salvage_value' => ['sometimes', 'numeric', 'min:0'],
            'is_liquid' => ['sometimes', 'boolean'],
            'metadata' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
