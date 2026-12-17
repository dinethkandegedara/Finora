<?php

declare(strict_types=1);

namespace App\Domains\Documents\Http\Requests;

use App\Domains\Documents\Enums\DocumentCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file'],
            'title' => ['nullable', 'string', 'max:180'],
            'document_category' => ['nullable', 'string', Rule::in(DocumentCategory::values())],
            'document_date' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer'],
            'attachable_type' => ['nullable', 'string', 'max:64'],
            'attachable_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
