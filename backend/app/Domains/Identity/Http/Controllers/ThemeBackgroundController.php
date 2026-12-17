<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ThemeBackgroundController
{
    private const MAX_FILE_SIZE_KB = 8192; // 8 MB

    /**
     * @var array<string, string>
     */
    private const ALLOWED_MIME_TO_EXT = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    public function show(Request $request): StreamedResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $disk = Storage::disk('private');
        $path = $this->findActiveBackgroundPath($user->id);

        if ($path === null || ! $disk->exists($path)) {
            return ApiResponder::error(
                'CUSTOM_BACKGROUND_NOT_FOUND',
                'No custom theme background has been uploaded.',
                404
            );
        }

        $mimeType = $this->detectStoredMime($path);

        return $disk->response($path, basename($path), [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function upload(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'image' => ['required', 'file', 'max:'.self::MAX_FILE_SIZE_KB],
        ]);

        /** @var UploadedFile $file */
        $file = $validated['image'];

        $detectedMime = $this->detectUploadedMime($file);
        if ($detectedMime === null || ! isset(self::ALLOWED_MIME_TO_EXT[$detectedMime])) {
            throw ValidationException::withMessages([
                'image' => ['Only valid PNG, JPG, and WebP images are supported.'],
            ]);
        }

        $extension = self::ALLOWED_MIME_TO_EXT[$detectedMime];
        $disk = Storage::disk('private');
        $directory = $this->userDirectory($user->id);

        $existingFiles = $disk->exists($directory) ? $disk->files($directory) : [];
        $filename = Str::uuid()->toString().'.'.$extension;

        $storedPath = $disk->putFileAs($directory, $file, $filename);
        if (! is_string($storedPath) || $storedPath === '') {
            return ApiResponder::error(
                'CUSTOM_BACKGROUND_UPLOAD_FAILED',
                'Unable to store custom background image.',
                500
            );
        }

        // Clean up any previously uploaded custom background images for this user.
        foreach ($existingFiles as $oldFile) {
            if ($oldFile !== $storedPath && $disk->exists($oldFile)) {
                $disk->delete($oldFile);
            }
        }

        return ApiResponder::ok([
            'has_custom_background' => true,
            'mime_type' => $detectedMime,
            'size_bytes' => $file->getSize(),
            'updated_at' => now()->toIso8601String(),
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $disk = Storage::disk('private');
        $directory = $this->userDirectory($user->id);

        if ($disk->exists($directory)) {
            foreach ($disk->files($directory) as $filePath) {
                $disk->delete($filePath);
            }
        }

        return ApiResponder::ok([
            'has_custom_background' => false,
        ]);
    }

    private function userDirectory(int $userId): string
    {
        return "theme-backgrounds/{$userId}";
    }

    private function findActiveBackgroundPath(int $userId): ?string
    {
        $disk = Storage::disk('private');
        $directory = $this->userDirectory($userId);

        if (! $disk->exists($directory)) {
            return null;
        }

        $files = $disk->files($directory);
        if ($files === []) {
            return null;
        }

        usort($files, static fn (string $a, string $b): int => $disk->lastModified($b) <=> $disk->lastModified($a));

        return $files[0];
    }

    private function detectUploadedMime(UploadedFile $file): ?string
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_readable($realPath)) {
            return null;
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($realPath);

        return is_string($mime) ? $mime : null;
    }

    private function detectStoredMime(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($ext) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
    }
}
