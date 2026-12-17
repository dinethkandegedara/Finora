<?php

declare(strict_types=1);

namespace App\Domains\Reports\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Reports\Models\ReportExport;
use App\Domains\Reports\Models\SavedReportPreset;
use App\Domains\Reports\Services\ReportExportService;
use App\Http\Controllers\Controller;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportPresetAndExportController extends Controller
{
    public function __construct(
        private readonly ReportExportService $exportService,
    ) {}

    public function listPresets(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $presets = SavedReportPreset::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderByDesc('is_pinned')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $presets]);
    }

    public function storePreset(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'report_type' => ['required', 'string', 'max:48'],
            'filters_json' => ['nullable', 'array'],
            'is_pinned' => ['sometimes', 'boolean'],
        ]);

        $preset = SavedReportPreset::query()->create([
            'user_id' => $user->id,
            'name' => (string) $validated['name'],
            'report_type' => (string) $validated['report_type'],
            'filters_json' => $validated['filters_json'] ?? [],
            'is_pinned' => (bool) ($validated['is_pinned'] ?? false),
        ]);

        return response()->json(['data' => $preset], 201);
    }

    public function destroyPreset(Request $request, SavedReportPreset $preset): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($preset->user_id !== $user->id) {
            throw new FinoraDomainException(ErrorCode::CROSS_TENANT_FORBIDDEN, 'Preset not found.', 404);
        }

        $preset->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function listExports(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $exports = ReportExport::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(25)
            ->get();

        return response()->json(['data' => $exports]);
    }

    public function storeExport(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'report_type' => ['required', 'string', 'max:48'],
            'format' => ['required', 'string', Rule::in(['csv', 'pdf'])],
            'filters' => ['nullable', 'array'],
        ]);

        $export = $this->exportService->generate(
            user: $user,
            reportType: (string) $validated['report_type'],
            format: (string) $validated['format'],
            filters: is_array($validated['filters'] ?? null) ? $validated['filters'] : [],
        );

        return response()->json(['data' => $export], 201);
    }

    public function downloadExport(Request $request, ReportExport $export): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($export->user_id !== $user->id || $export->storage_path === null) {
            throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Report export not found.', 404);
        }

        $disk = Storage::disk('private');
        if (! $disk->exists($export->storage_path)) {
            throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Report export file missing.', 404);
        }

        $filename = sprintf('finora-%s-%d.%s', $export->report_type, $export->id, $export->format);
        $mime = $export->format === 'pdf' ? 'application/pdf' : 'text/csv; charset=UTF-8';

        return $disk->response($export->storage_path, $filename, [
            'Content-Type' => $mime,
            'Content-Disposition' => sprintf('attachment; filename="%s"', $filename),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
