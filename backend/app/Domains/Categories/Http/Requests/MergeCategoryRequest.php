<?php

declare(strict_types=1);

namespace App\Domains\Categories\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MergeCategoryRequest extends FormRequest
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
            'target_category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('user_id', $userId)],
        ];
    }
}
