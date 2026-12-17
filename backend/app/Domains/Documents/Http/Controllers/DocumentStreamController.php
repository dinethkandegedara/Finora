<?php

declare(strict_types=1);

namespace App\Domains\Documents\Http\Controllers;

use App\Domains\Documents\Enums\DocumentAccessAction;
use App\Domains\Documents\Models\DocumentAccessLog;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentStreamController extends Controller
{
    public function download(Request $request, FinancialDocument $document): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $document);

        $disk = Storage::disk($document->storage_disk ?: 'private');
        if (! $disk->exists($document->storage_path)) {
            throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Document file is missing from private storage.', 404);
        }

        DocumentAccessLog::query()->create([
            'user_id' => $user->id,
            'financial_document_id' => $document->id,
            'action' => DocumentAccessAction::Downloaded,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent() !== null ? Str::limit($request->userAgent(), 512, '') : null,
        ]);

        $safeFilename = str_replace(['"', '\\', "\r", "\n"], '_', $document->original_filename);

        return $disk->response($document->storage_path, $safeFilename, [
            'Content-Type' => $document->detected_mime_type,
            'Content-Disposition' => sprintf('attachment; filename="%s"', $safeFilename),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function preview(Request $request, FinancialDocument $document): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $document);

        $disk = Storage::disk($document->storage_disk ?: 'private');
        if (! $disk->exists($document->storage_path)) {
            throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Document file is missing from private storage.', 404);
        }

        DocumentAccessLog::query()->create([
            'user_id' => $user->id,
            'financial_document_id' => $document->id,
            'action' => DocumentAccessAction::Previewed,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent() !== null ? Str::limit($request->userAgent(), 512, '') : null,
        ]);

        $safeFilename = str_replace(['"', '\\', "\r", "\n"], '_', $document->original_filename);

        return $disk->response($document->storage_path, $safeFilename, [
            'Content-Type' => $document->detected_mime_type,
            'Content-Disposition' => sprintf('inline; filename="%s"', $safeFilename),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function storageUsage(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = FinancialDocument::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id);

        $usedBytes = (int) (clone $query)->sum('file_size_bytes');
        $documentCount = (clone $query)->count();
        $quotaBytes = (int) config('finora.documents.user_quota_bytes', 500 * 1024 * 1024);
        $usagePercent = $quotaBytes > 0 ? round(($usedBytes / $quotaBytes) * 100, 2) : 0.0;

        return response()->json([
            'data' => [
                'used_bytes' => $usedBytes,
                'quota_bytes' => $quotaBytes,
                'usage_percent' => $usagePercent,
                'document_count' => $documentCount,
            ],
        ]);
    }
}
