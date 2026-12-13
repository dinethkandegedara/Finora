<?php

declare(strict_types=1);

use App\Domains\Identity\Services\UserProvisioningService;
use App\Domains\Ledger\Exceptions\FxRateUnavailableException;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Services\ExchangeRateResolverService;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('resolves same-currency 1.0, manual override, exact date, prior date, and inverse FX rates', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'FX Tester',
        'email' => 'fx@example.com',
        'password' => 'StrongPass#2026!',
    ]);
    $resolver = app(ExchangeRateResolverService::class);

    // 1. Identity
    expect($resolver->resolve($user->id, 'USD', 'USD', '2026-12-01')->rate)->toBe('1.0000000000');

    // 2. Manual override takes top precedence
    expect($resolver->resolve($user->id, 'USD', 'LKR', '2026-12-01', '305.5')->rate)->toBe('305.5000000000');

    // 3. System rate on Nov 15 & Dec 10; historical query on Nov 20 resolves to Nov 15 (never Dec 10!)
    ExchangeRate::query()->create([
        'user_id' => null,
        'from_currency_code' => 'USD',
        'to_currency_code' => 'LKR',
        'rate' => '300.0000000000',
        'rate_date' => '2026-11-15',
        'source' => 'system_feed',
    ]);
    ExchangeRate::query()->create([
        'user_id' => null,
        'from_currency_code' => 'USD',
        'to_currency_code' => 'LKR',
        'rate' => '310.0000000000',
        'rate_date' => '2026-12-10',
        'source' => 'system_feed',
    ]);

    $historical = $resolver->resolve($user->id, 'USD', 'LKR', '2026-11-20');
    expect($historical->rate)->toBe('300.0000000000')
        ->and($historical->rateDate)->toBe('2026-11-15');

    // 4. Inverse lookup LKR -> USD (1 / 300 = 0.0033333333)
    $inverse = $resolver->resolve($user->id, 'LKR', 'USD', '2026-11-20');
    expect($inverse->rate)->toBe('0.0033333333')
        ->and($inverse->isInverse)->toBeTrue();

    // 5. Missing pair fails loudly with FX_RATE_UNAVAILABLE (422)
    expect(fn () => $resolver->resolve($user->id, 'EUR', 'KWD', '2026-12-01'))
        ->toThrow(FxRateUnavailableException::class);
});

it('isolates user manual exchange rates per tenant via /api/v1/exchange-rates', function (): void {
    $service = app(UserProvisioningService::class);
    $userA = $service->provision(['name' => 'FX A', 'email' => 'fx-a@example.com', 'password' => 'StrongPass#2026!']);
    $userB = $service->provision(['name' => 'FX B', 'email' => 'fx-b@example.com', 'password' => 'StrongPass#2026!']);

    $tokenA = $userA->createToken('Browser')->plainTextToken;
    $tokenB = $userB->createToken('Browser')->plainTextToken;

    $this->withToken($tokenA)->postJson('/api/v1/exchange-rates', [
        'from_currency_code' => 'USD',
        'to_currency_code' => 'LKR',
        'rate' => '302.25',
        'rate_date' => '2026-12-01',
    ])->assertCreated()
        ->assertJsonPath('data.rate', '302.2500000000');

    // User A resolves their own rate
    $this->withToken($tokenA)
        ->getJson('/api/v1/exchange-rates/resolve?from=USD&to=LKR&date=2026-12-01')
        ->assertOk()
        ->assertJsonPath('data.rate', '302.2500000000');

    // User B does NOT see User A's private manual rate -> 422 FX_RATE_UNAVAILABLE
    $this->app->make('auth')->forgetGuards();
    $this->withToken($tokenB)
        ->getJson('/api/v1/exchange-rates/resolve?from=USD&to=LKR&date=2026-12-01')
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'FX_RATE_UNAVAILABLE');
});
