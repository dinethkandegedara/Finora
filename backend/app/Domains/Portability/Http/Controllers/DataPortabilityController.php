<?php

declare(strict_types=1);

namespace App\Domains\Portability\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Portability\Services\DataPortabilityService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataPortabilityController extends Controller
{
    public function __construct(
        private readonly DataPortabilityService $portabilityService,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $this->portabilityService->exportUserArchive($user);

        return response()->json([
            'data' => [
                'filename' => $result['filename'],
                'sha256' => $result['sha256'],
                'size_bytes' => $result['size_bytes'],
                'counts' => $result['counts'],
            ],
        ]);
    }

    public function download(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $this->portabilityService->exportUserArchive($user);

        return Storage::disk('private')->response($result['path'], $result['filename'], [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => sprintf('attachment; filename="%s"', $result['filename']),
            'X-Finora-Archive-SHA256' => $result['sha256'],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
