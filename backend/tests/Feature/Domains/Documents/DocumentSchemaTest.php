<?php

declare(strict_types=1);

use App\Domains\Categories\Models\Tag;
use App\Domains\Documents\Enums\DocumentAccessAction;
use App\Domains\Documents\Enums\DocumentCategory;
use App\Domains\Documents\Models\DocumentAccessLog;
use App\Domains\Documents\Models\DocumentAttachment;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Identity\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('supports all 11 document categories, polymorphic uniqueness, HasTags, and DocumentAccessLog immutability', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();

    expect(DocumentCategory::cases())->toHaveCount(11);

    foreach (DocumentCategory::cases() as $category) {
        $doc = FinancialDocument::factory()->create([
            'user_id' => $user->id,
            'document_category' => $category,
        ]);
        expect($doc->document_category)->toBe($category)
            ->and($doc->storage_disk)->toBe('private');
    }

    $doc = FinancialDocument::query()->withoutTenantScope()->where('user_id', $user->id)->firstOrFail();

    // HasTags support
    $tag = Tag::query()->create(['user_id' => $user->id, 'name' => 'Tax 2026', 'slug' => 'tax-2026']);
    $doc->syncUserTags($user, [$tag->id]);
    expect($doc->tags()->count())->toBe(1);

    // Polymorphic attachment uniqueness
    DocumentAttachment::query()->create([
        'user_id' => $user->id,
        'financial_document_id' => $doc->id,
        'attachable_type' => 'transaction',
        'attachable_id' => 42,
    ]);

    expect(fn () => DocumentAttachment::query()->create([
        'user_id' => $user->id,
        'financial_document_id' => $doc->id,
        'attachable_type' => 'transaction',
        'attachable_id' => 42,
    ]))->toThrow(QueryException::class);

    // DocumentAccessLog append-only immutability
    $log = DocumentAccessLog::query()->create([
        'user_id' => $user->id,
        'financial_document_id' => $doc->id,
        'action' => DocumentAccessAction::Uploaded,
        'ip_address' => '127.0.0.1',
    ]);

    expect(fn () => $log->update(['ip_address' => '10.0.0.1']))->toThrow(LogicException::class);
    expect(fn () => $log->delete())->toThrow(LogicException::class);

    // Policy tenant isolation
    expect($user->can('view', $doc))->toBeTrue()
        ->and($other->can('view', $doc))->toBeFalse();
});
