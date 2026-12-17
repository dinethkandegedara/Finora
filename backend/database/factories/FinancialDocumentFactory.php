<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Documents\Enums\DocumentCategory;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FinancialDocument>
 */
class FinancialDocumentFactory extends Factory
{
    protected $model = FinancialDocument::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $uuid = (string) Str::uuid();

        return [
            'user_id' => User::factory(),
            'public_uuid' => $uuid,
            'title' => $this->faker->sentence(3),
            'document_category' => DocumentCategory::Receipt,
            'storage_disk' => 'private',
            'storage_path' => sprintf('documents/1/%s/%s/%s.pdf', now()->format('Y'), now()->format('m'), $uuid),
            'original_filename' => 'receipt.pdf',
            'detected_mime_type' => 'application/pdf',
            'file_size_bytes' => 24576,
            'sha256_checksum' => hash('sha256', $uuid),
            'document_date' => now()->format('Y-m-d'),
            'expires_at' => null,
            'reference_number' => null,
            'notes' => null,
            'is_archived' => false,
        ];
    }
}
