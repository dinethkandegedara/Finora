<?php

declare(strict_types=1);

namespace App\Domains\Documents\Http\Controllers;

use App\Domains\Documents\Enums\DocumentCategory;
use App\Domains\Documents\Http\Requests\StoreDocumentRequest;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Documents\Services\DocumentQueryService;
use App\Domains\Documents\Services\DocumentUploadService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DocumentController extends Controller
{
    public function __construct(
        private readonly DocumentUploadService $uploadService,
        private readonly DocumentQueryService $queryService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', FinancialDocument::class);

        $paginator = $this->queryService->search(
            user: $user,
            filters: $request->all(),
            perPage: (int) $request->query('per_page', '20'),
        );

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function expiring(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', FinancialDocument::class);

        $days = (int) $request->query('days', '30');
        $docs = $this->queryService->expiring($user, $days);

        return response()->json([
            'data' => $docs,
        ]);
    }

    public function update(Request $request, FinancialDocument $document): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $document);

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:180'],
            'document_category' => ['sometimes', 'string', Rule::in(DocumentCategory::values())],
            'document_date' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_archived' => ['sometimes', 'boolean'],
            'tag_ids' => ['sometimes', 'array'],
            'tag_ids.*' => ['integer'],
        ]);

        $updated = $this->queryService->updateMetadata($user, $document, $validated);

        return response()->json([
            'data' => $updated,
        ]);
    }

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
