<?php

declare(strict_types=1);

namespace App\Domains\Documents\Services;

use App\Domains\Documents\Enums\AttachableEntityType;
use App\Domains\Documents\Enums\DocumentAccessAction;
use App\Domains\Documents\Models\DocumentAccessLog;
use App\Domains\Documents\Models\DocumentAttachment;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class DocumentAttachmentService
{
    public function attach(
        User $user,
        FinancialDocument $document,
        string $attachableType,
        int $attachableId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): DocumentAttachment {
        $type = $this->resolveAndVerifyTarget($user, $attachableType, $attachableId);

        $attachment = DocumentAttachment::query()->firstOrCreate([
            'user_id' => $user->id,
            'financial_document_id' => $document->id,
            'attachable_type' => $type->value,
            'attachable_id' => $attachableId,
        ]);

        DocumentAccessLog::query()->create([
            'user_id' => $user->id,
            'financial_document_id' => $document->id,
            'action' => DocumentAccessAction::Attached,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent !== null ? Str::limit($userAgent, 512, '') : null,
        ]);

        return $attachment;
    }

    public function detach(
        User $user,
        FinancialDocument $document,
        string $attachableType,
        int $attachableId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $type = AttachableEntityType::tryFrom($attachableType);
        if ($type === null) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Invalid attachable_type supplied.',
                422,
                ['attachable_type' => ['Unsupported attachable entity type.']],
            );
        }

        DocumentAttachment::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('financial_document_id', $document->id)
            ->where('attachable_type', $type->value)
            ->where('attachable_id', $attachableId)
            ->delete();

        DocumentAccessLog::query()->create([
            'user_id' => $user->id,
            'financial_document_id' => $document->id,
            'action' => DocumentAccessAction::Detached,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent !== null ? Str::limit($userAgent, 512, '') : null,
        ]);
    }

    /**
     * @return Collection<int, FinancialDocument>
     */
    public function listForTarget(User $user, string $attachableType, int $attachableId): Collection
    {
        $type = $this->resolveAndVerifyTarget($user, $attachableType, $attachableId);

        $documentIds = DocumentAttachment::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('attachable_type', $type->value)
            ->where('attachable_id', $attachableId)
            ->pluck('financial_document_id');

        return FinancialDocument::query()
            ->withoutTenantScope()
            ->with('tags')
            ->withCount('attachments')
            ->where('user_id', $user->id)
            ->whereIn('id', $documentIds)
            ->orderByDesc('created_at')
            ->get();
    }

    private function resolveAndVerifyTarget(User $user, string $attachableType, int $attachableId): AttachableEntityType
    {
        $type = AttachableEntityType::tryFrom($attachableType);
        if ($type === null) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Invalid attachable_type supplied.',
                422,
                ['attachable_type' => ['Unsupported attachable entity type.']],
            );
        }

        $modelClass = $type->modelClass();
        $exists = $modelClass::query()
            ->withoutGlobalScopes()
            ->where('id', $attachableId)
            ->where('user_id', $user->id)
            ->exists();

        if (! $exists) {
            throw new FinoraDomainException(
                ErrorCode::CROSS_TENANT_FORBIDDEN,
                'Target entity was not found or does not belong to the authenticated user.',
                404,
            );
        }

        return $type;
    }
}
