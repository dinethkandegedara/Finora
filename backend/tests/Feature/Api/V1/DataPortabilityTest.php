<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('generates and downloads full user JSON portability archive with SHA-256 checksum header', function (): void {
    Storage::fake('private');
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/portability/summary')
        ->assertOk()
        ->assertJsonStructure([
            'data' => ['filename', 'sha256', 'size_bytes', 'counts'],
        ]);

    $dl = $this->actingAs($user)->get('/api/v1/portability/download');
    $dl->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect((string) $dl->headers->get('X-Finora-Archive-SHA256'))->toHaveLength(64);
});
