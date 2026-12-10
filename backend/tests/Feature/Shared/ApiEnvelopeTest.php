<?php

declare(strict_types=1);

use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;

test('api v1 success response includes success true, meta.request_id and X-Request-Id header', function (): void {
    $response = $this->getJson('/api/v1/health');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'ok')
        ->assertJsonStructure([
            'success',
            'data' => ['status', 'checks' => ['database', 'storage'], 'version', 'timezone', 'timestamp_utc'],
            'meta' => ['request_id'],
        ]);

    $headerId = $response->headers->get('X-Request-Id');
    expect($headerId)->toBeString()->not->toBeEmpty()
        ->and($response->json('meta.request_id'))->toBe($headerId);
});

test('AttachRequestId echoes valid client X-Request-Id and sanitizes invalid header values', function (): void {
    $validId = 'req-12345678-abcd-4ef0-9123-456789abcdef';

    $echo = $this->withHeader('X-Request-Id', $validId)->getJson('/api/v1/health');
    $echo->assertOk()
        ->assertHeader('X-Request-Id', $validId)
        ->assertJsonPath('meta.request_id', $validId);

    $malicious = "bad-id\r\nInjected: true";
    $sanitized = $this->withHeader('X-Request-Id', $malicious)->getJson('/api/v1/health');
    $sanitized->assertOk();
    $returnedId = (string) $sanitized->headers->get('X-Request-Id');

    expect($returnedId)->not->toBe($malicious)
        ->and($returnedId)->toMatch('/^[0-9a-f\-]{36}$/i');
});

test('unknown api v1 route returns canonical 404 NOT_FOUND error envelope', function (): void {
    $response = $this->getJson('/api/v1/does-not-exist-route');

    $response->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', ErrorCode::NOT_FOUND->value)
        ->assertJsonStructure([
            'success',
            'error' => ['code', 'message', 'details'],
            'meta' => ['request_id'],
        ]);

    expect($response->headers->get('X-Request-Id'))->toBe($response->json('meta.request_id'));
});

test('validation error returns 422 VALIDATION_FAILED with field details', function (): void {
    Route::middleware('api')->post('/api/v1/_test/validate', static function (Request $request) {
        $request->validate([
            'amount' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
        ]);

        return ApiResponder::ok();
    });

    $response = $this->postJson('/api/v1/_test/validate', ['amount' => '1e5']);

    $response->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', ErrorCode::VALIDATION_FAILED->value)
        ->assertJsonStructure([
            'success',
            'error' => ['code', 'message', 'details' => ['amount']],
            'meta' => ['request_id'],
        ]);
});

test('FinoraDomainException renders structured 409 conflict envelope', function (): void {
    Route::middleware('api')->post('/api/v1/_test/conflict', static function (): never {
        throw new FinoraDomainException(
            ErrorCode::DUPLICATE_IDEMPOTENCY_CONFLICT,
            'Idempotency-Key was reused with a different payload.',
            409,
            ['idempotency_key' => 'key-abc-123'],
        );
    });

    $response = $this->postJson('/api/v1/_test/conflict');

    $response->assertConflict()
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', ErrorCode::DUPLICATE_IDEMPOTENCY_CONFLICT->value)
        ->assertJsonPath('error.details.idempotency_key', 'key-abc-123');
});

test('unhandled 500 error hides raw exception message when APP_DEBUG is false', function (): void {
    config()->set('app.debug', false);

    Route::middleware('api')->get('/api/v1/_test/crash', static function (): never {
        throw new RuntimeException('SQLSTATE[42S02]: secret internal database table leak');
    });

    $response = $this->getJson('/api/v1/_test/crash');

    $response->assertStatus(500)
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', ErrorCode::INTERNAL_ERROR->value)
        ->assertJsonPath('error.message', 'An unexpected server error occurred.');

    expect((string) $response->getContent())->not->toContain('SQLSTATE');
});

test('ApiResponder paginated helper returns canonical pagination meta and links', function (): void {
    Route::middleware('api')->get('/api/v1/_test/paginated', static function () {
        $paginator = new LengthAwarePaginator(
            [['id' => 1, 'amount' => '100.00'], ['id' => 2, 'amount' => '250.50']],
            total: 10,
            perPage: 2,
            currentPage: 1,
            options: ['path' => '/api/v1/_test/paginated'],
        );

        return ApiResponder::paginated($paginator);
    });

    $response = $this->getJson('/api/v1/_test/paginated');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total', 10)
        ->assertJsonPath('meta.last_page', 5)
        ->assertJsonPath('links.prev', null)
        ->assertJsonCount(2, 'data');
});
