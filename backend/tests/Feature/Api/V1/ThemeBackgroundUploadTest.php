<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    Storage::fake('private');
});

function createValidPngBytes(): string
{
    // Minimal valid 1x1 PNG binary
    $decoded = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        true
    );

    return is_string($decoded) ? $decoded : '';
}

it('uploads, streams, replaces (cleaning up previous file), and deletes custom theme background', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    // 1. Initial GET returns 404 when no background is uploaded
    $this->getJson('/api/v1/profile/theme-background')
        ->assertNotFound();

    // 2. Upload first valid PNG
    $firstFile = UploadedFile::fake()->createWithContent('first.png', createValidPngBytes());
    $uploadResponse = $this->post('/api/v1/profile/theme-background', [
        'image' => $firstFile,
    ], ['Accept' => 'application/json']);

    $uploadResponse->assertOk()
        ->assertJsonPath('data.has_custom_background', true)
        ->assertJsonPath('data.mime_type', 'image/png');

    $filesAfterFirst = Storage::disk('private')->files("theme-backgrounds/{$user->id}");
    expect($filesAfterFirst)->toHaveCount(1);
    $firstStoredPath = $filesAfterFirst[0];

    // 3. Stream returns 200 with nosniff and image/png
    $streamResponse = $this->get('/api/v1/profile/theme-background');
    $streamResponse->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // 4. Upload second PNG replaces first and deletes old file
    $secondFile = UploadedFile::fake()->createWithContent('second.png', createValidPngBytes());
    $this->post('/api/v1/profile/theme-background', [
        'image' => $secondFile,
    ], ['Accept' => 'application/json'])->assertOk();

    $filesAfterSecond = Storage::disk('private')->files("theme-backgrounds/{$user->id}");
    expect($filesAfterSecond)->toHaveCount(1);
    expect($filesAfterSecond[0])->not->toBe($firstStoredPath);
    expect(Storage::disk('private')->exists($firstStoredPath))->toBeFalse();

    // 5. Delete removes custom background cleanly
    $this->deleteJson('/api/v1/profile/theme-background')
        ->assertOk()
        ->assertJsonPath('data.has_custom_background', false);

    expect(Storage::disk('private')->files("theme-backgrounds/{$user->id}"))->toHaveCount(0);
    $this->getJson('/api/v1/profile/theme-background')->assertNotFound();
});

it('rejects spoofed non-image files claiming to be PNG', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $spoofed = UploadedFile::fake()->createWithContent('malicious.png', '<?php echo "hacked"; ?>');

    $this->post('/api/v1/profile/theme-background', [
        'image' => $spoofed,
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['image']]]);

    expect(Storage::disk('private')->files("theme-backgrounds/{$user->id}"))->toHaveCount(0);
});

it('isolates custom theme backgrounds strictly per user', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    Sanctum::actingAs($userA);
    $fileA = UploadedFile::fake()->createWithContent('a.png', createValidPngBytes());
    $this->post('/api/v1/profile/theme-background', [
        'image' => $fileA,
    ], ['Accept' => 'application/json'])->assertOk();

    Sanctum::actingAs($userB);
    $this->getJson('/api/v1/profile/theme-background')->assertNotFound();
});
