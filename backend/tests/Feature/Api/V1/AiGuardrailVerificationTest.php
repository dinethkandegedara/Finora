<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Intelligence\Services\PiiRedactionService;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('redacts emails, card/account numbers, and phone numbers before AI processing', function (): void {
    $redactor = app(PiiRedactionService::class);
    $clean = $redactor->redact('My email is test@example.com, card 4111-2222-3333-4444, phone +94 77 123 4567.');

    expect($clean)->not->toContain('test@example.com')
        ->and($clean)->not->toContain('4111-2222-3333-4444')
        ->and($clean)->toContain('[REDACTED_EMAIL]')
        ->and($clean)->toContain('[REDACTED_ACCOUNT]');
});

test('generates deterministic insights, explains context, and handles read-only AI conversation with cross-tenant isolation', function (): void {
    $this->seed(CurrencySeeder::class);
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    // Generate insights
    $this->actingAs($owner)->postJson('/api/v1/intelligence/insights/generate')
        ->assertOk()
        ->assertJsonPath('data.generated_count', 1);

    $this->actingAs($owner)->getJson('/api/v1/intelligence/insights')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // Contextual explainer
    $this->actingAs($owner)->postJson('/api/v1/intelligence/explain', ['topic' => 'spending'])
        ->assertOk()
        ->assertJsonPath('data.provider', 'deterministic_fallback');

    // Conversational AI message with PII stripped
    $msgRes = $this->actingAs($owner)->postJson('/api/v1/intelligence/conversations/messages', [
        'message' => 'Summarize my budget for owner@example.com',
    ])->assertCreated();

    $convId = (int) $msgRes->json('data.conversation_id');
    expect((string) $msgRes->json('data.user_message.content'))->toContain('[REDACTED_EMAIL]')
        ->and((string) $msgRes->json('data.assistant_message.provider'))->toBe('deterministic_fallback');

    // Cross-tenant conversation access denied
    $this->actingAs($intruder)->postJson('/api/v1/intelligence/conversations/messages', [
        'conversation_id' => $convId,
        'message' => 'Steal context',
    ])->assertNotFound();
});
