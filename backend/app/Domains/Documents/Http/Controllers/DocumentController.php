<?php

declare(strict_types=1);

namespace App\Domains\Documents\Http\Controllers;

use App\Domains\Documents\Http\Requests\StoreDocumentRequest;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Documents\Services\DocumentUploadService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

class DocumentController extends Controller
{
    public function __construct(
        private readonly DocumentUploadService $uploadService,
    ) {}

    public function store(StoreDocumentRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', FinancialDocument::class);

        /** @var UploadedFile $file */
        $file = $request->file('file');

        $result = $this->uploadService->upload(
            user: $user,
            file: $file,
            metadata: $request->validated(),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json([
            'data' => $result['document'],
            'meta' => [
                'duplicate_of_document_id' => $result['duplicate_of_document_id'],
            ],
        ], 201);
    }

    public function destroy(Request $request, FinancialDocument $document): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('delete', $document);

        $this->uploadService->delete($user, $document);

        return response()->json([
            'data' => ['deleted' => true],
        ]);
    }
}
