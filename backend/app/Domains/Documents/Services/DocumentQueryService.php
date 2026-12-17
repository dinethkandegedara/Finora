<?php

declare(strict_types=1);

namespace App\Domains\Documents\Services;

use App\Domains\Documents\Enums\DocumentCategory;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class DocumentQueryService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, FinancialDocument>
     */
    public function search(User $user, array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = FinancialDocument::query()
            ->withoutTenantScope()
            ->with('tags')
            ->withCount('attachments')
            ->where('user_id', $user->id);

        if (empty($filters['include_archived'])) {
            $query->where('is_archived', false);
        }

        if (! empty($filters['document_category'])) {
            $query->where('document_category', (string) $filters['document_category']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('document_date', '>=', (string) $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('document_date', '<=', (string) $filters['date_to']);
        }

        if (! empty($filters['unattached_only'])) {
            $query->doesntHave('attachments');
        }

        if (! empty($filters['tag_ids']) && is_array($filters['tag_ids'])) {
            $tagIds = array_values(array_map(intval(...), $filters['tag_ids']));
            if ($tagIds !== []) {
                $query->whereHas('tags', static fn (Builder $q): Builder => $q->whereIn('tags.id', $tagIds));
            }
        }

        $today = CarbonImmutable::today();
        if (! empty($filters['expiration_status'])) {
            match ((string) $filters['expiration_status']) {
                'expired' => $query->whereNotNull('expires_at')->whereDate('expires_at', '<', $today->format('Y-m-d')),
                'expiring_30d' => $query->whereNotNull('expires_at')
                    ->whereDate('expires_at', '>=', $today->format('Y-m-d'))
                    ->whereDate('expires_at', '<=', $today->addDays(30)->format('Y-m-d')),
                'valid' => $query->whereNotNull('expires_at')->whereDate('expires_at', '>', $today->addDays(30)->format('Y-m-d')),
                'no_expiry' => $query->whereNull('expires_at'),
                default => null,
            };
        }

        if (! empty($filters['search'])) {
            $term = '%'.trim((string) $filters['search']).'%';
            $query->where(static function (Builder $q) use ($term): void {
                $q->where('title', 'like', $term)
                    ->orWhere('original_filename', 'like', $term)
                    ->orWhere('reference_number', 'like', $term)
                    ->orWhere('notes', 'like', $term);
            });
        }

        return $query->orderByDesc('created_at')->paginate(max(1, min(100, $perPage)));
    }

    /**
     * @return Collection<int, FinancialDocument>
     */
    public function expiring(User $user, int $days = 30): Collection
    {
        $cutoff = CarbonImmutable::today()->addDays(max(1, min(365, $days)))->format('Y-m-d');

        return FinancialDocument::query()
            ->withoutTenantScope()
            ->with('tags')
            ->withCount('attachments')
            ->where('user_id', $user->id)
            ->where('is_archived', false)
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<=', $cutoff)
            ->orderBy('expires_at')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateMetadata(User $user, FinancialDocument $document, array $data): FinancialDocument
    {
        $updates = [];

        if (array_key_exists('title', $data)) {
            $updates['title'] = (string) $data['title'];
        }
        if (array_key_exists('document_category', $data)) {
            $updates['document_category'] = DocumentCategory::from((string) $data['document_category']);
        }
        if (array_key_exists('document_date', $data)) {
            $updates['document_date'] = $data['document_date'] !== '' ? $data['document_date'] : null;
        }
        if (array_key_exists('expires_at', $data)) {
            $updates['expires_at'] = $data['expires_at'] !== '' ? $data['expires_at'] : null;
        }
        if (array_key_exists('reference_number', $data)) {
            $updates['reference_number'] = $data['reference_number'] !== '' ? $data['reference_number'] : null;
        }
        if (array_key_exists('notes', $data)) {
            $updates['notes'] = $data['notes'] !== '' ? $data['notes'] : null;
        }
        if (array_key_exists('is_archived', $data)) {
            $updates['is_archived'] = (bool) $data['is_archived'];
        }

        if ($updates !== []) {
            $document->update($updates);
        }

        if (array_key_exists('tag_ids', $data) && is_array($data['tag_ids'])) {
            /** @var list<int> $tagIds */
            $tagIds = array_values(array_map(intval(...), $data['tag_ids']));
            $document->syncUserTags($user, $tagIds);
        }

        return $document->fresh(['tags'])?->loadCount('attachments') ?? $document;
    }
}
