<?php

declare(strict_types=1);

namespace App\Domains\Documents\Http\Controllers;

use App\Domains\Documents\Enums\AttachableEntityType;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Documents\Services\DocumentAttachmentService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DocumentAttachmentController extends Controller
{
    public function __construct(
        private readonly DocumentAttachmentService $attachmentService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'attachable_type' => ['required', 'string', Rule::in(AttachableEntityType::values())],
            'attachable_id' => ['required', 'integer', 'min:1'],
        ]);

        $documents = $this->attachmentService->listForTarget(
            user: $user,
            attachableType: (string) $validated['attachable_type'],
            attachableId: (int) $validated['attachable_id'],
        );

        return response()->json([
            'data' => $documents,
        ]);
    }

    public function store(Request $request, FinancialDocument $document): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $document);

        $validated = $request->validate([
            'attachable_type' => ['required', 'string', Rule::in(AttachableEntityType::values())],
            'attachable_id' => ['required', 'integer', 'min:1'],
        ]);

        $attachment = $this->attachmentService->attach(
            user: $user,
            document: $document,
            attachableType: (string) $validated['attachable_type'],
            attachableId: (int) $validated['attachable_id'],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json([
            'data' => $attachment,
        ]);
    }

    public function destroy(Request $request, FinancialDocument $document): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $document);

        $validated = $request->validate([
            'attachable_type' => ['required', 'string', Rule::in(AttachableEntityType::values())],
            'attachable_id' => ['required', 'integer', 'min:1'],
        ]);

        $this->attachmentService->detach(
            user: $user,
            document: $document,
            attachableType: (string) $validated['attachable_type'],
            attachableId: (int) $validated['attachable_id'],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json([
            'data' => ['detached' => true],
        ]);
    }
}
