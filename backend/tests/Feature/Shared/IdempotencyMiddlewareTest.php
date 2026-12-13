<?php

declare(strict_types=1);

use App\Domains\Identity\Services\UserProvisioningService;
use App\Shared\Http\ApiResponder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('replays cached 201 response on duplicate Idempotency-Key, rejects mutated payload with 409, and does not cache 422', function (): void {
    $executions = 0;

    Route::middleware(['api', 'auth:sanctum', 'idempotent'])->post('/api/v1/_test/idempotent-write', function (Request $request) use (&$executions) {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
        ]);
        $executions++;

        return ApiResponder::created(['execution_number' => $executions, 'amount' => $validated['amount']]);
    });

    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Idem User',
        'email' => 'idem@example.com',
        'password' => 'StrongPass#2026!',
    ]);
    $token = $user->createToken('Browser')->plainTextToken;

    // 1. Validation failure (422) is NOT cached
    $this->withToken($token)
        ->withHeader('Idempotency-Key', 'idem-key-001')
        ->postJson('/api/v1/_test/idempotent-write', ['amount' => 0])
        ->assertStatus(422);

    // 2. First valid POST executes handler once
    $first = $this->withToken($token)
        ->withHeader('Idempotency-Key', 'idem-key-001')
        ->postJson('/api/v1/_test/idempotent-write', ['amount' => 250]);
    $first->assertCreated()->assertJsonPath('data.execution_number', 1);
    expect($executions)->toBe(1);

    // 3. Duplicate POST with identical key + payload replays without re-executing handler
    $replay = $this->withToken($token)
        ->withHeader('Idempotency-Key', 'idem-key-001')
        ->postJson('/api/v1/_test/idempotent-write', ['amount' => 250]);
    $replay->assertCreated()
        ->assertHeader('X-Idempotent-Replay', 'true')
        ->assertJsonPath('data.execution_number', 1);
    expect($executions)->toBe(1);

    // 4. Same key with mutated payload returns 409 Conflict
    $this->withToken($token)
        ->withHeader('Idempotency-Key', 'idem-key-001')
        ->postJson('/api/v1/_test/idempotent-write', ['amount' => 999])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'DUPLICATE_IDEMPOTENCY_CONFLICT');
});
