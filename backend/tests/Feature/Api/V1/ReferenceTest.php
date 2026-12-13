<?php

declare(strict_types=1);

use App\Domains\Reference\Http\Controllers\ReferenceController;
use App\Domains\Reference\Models\Country;
use App\Domains\Reference\Models\Currency;
use Database\Seeders\CountrySeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::forget(ReferenceController::CACHE_KEY_CURRENCIES);
    Cache::forget(ReferenceController::CACHE_KEY_COUNTRIES);
    Cache::forget(ReferenceController::CACHE_KEY_TIMEZONES);
});

it('seeds ISO currencies with authoritative decimal_digits and exposes GET /api/v1/reference/currencies', function (): void {
    $this->seed(DatabaseSeeder::class);

    $response = $this->getJson('/api/v1/reference/currencies');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'success',
            'data' => [
                '*' => ['code', 'name', 'symbol', 'decimal_digits', 'symbol_position'],
            ],
            'meta' => ['count', 'request_id'],
        ]);

    /** @var list<array{code: string, name: string, symbol: string, decimal_digits: int, symbol_position: string}> $items */
    $items = $response->json('data');
    $byCode = collect($items)->keyBy('code');

    expect($byCode->get('LKR')['decimal_digits'])->toBe(2)
        ->and($byCode->get('USD')['decimal_digits'])->toBe(2)
        ->and($byCode->get('JPY')['decimal_digits'])->toBe(0)
        ->and($byCode->get('KWD')['decimal_digits'])->toBe(3)
        ->and(Cache::has(ReferenceController::CACHE_KEY_CURRENCIES))->toBeTrue();
});

it('filters currencies and countries via ?search= query parameter', function (): void {
    $this->seed(DatabaseSeeder::class);

    $currencyRes = $this->getJson('/api/v1/reference/currencies?search=rupee');
    $currencyRes->assertOk();
    $currencyCodes = collect($currencyRes->json('data'))->pluck('code')->all();
    expect($currencyCodes)->toContain('LKR', 'INR');

    $countryRes = $this->getJson('/api/v1/reference/countries?search=sri');
    $countryRes->assertOk()
        ->assertJsonPath('meta.count', 1)
        ->assertJsonPath('data.0.code', 'LK')
        ->assertJsonPath('data.0.default_currency_code', 'LKR')
        ->assertJsonPath('data.0.default_timezone', 'Asia/Colombo')
        ->assertJsonPath('data.0.default_fy_start_month', 4)
        ->assertJsonPath('data.0.default_fy_start_day', 1);
});

it('returns cached IANA timezones with search filtering', function (): void {
    $response = $this->getJson('/api/v1/reference/timezones?search=Colombo');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.0.identifier', 'Asia/Colombo')
        ->assertJsonPath('data.0.region', 'Asia')
        ->assertJsonPath('data.0.utc_offset', 'UTC+05:30');

    expect(Cache::has(ReferenceController::CACHE_KEY_TIMEZONES))->toBeTrue();
});

it('keeps CurrencySeeder and CountrySeeder strictly idempotent on repeated execution', function (): void {
    $this->seed(CurrencySeeder::class);
    $this->seed(CountrySeeder::class);

    $initialCurrencyCount = Currency::query()->count();
    $initialCountryCount = Country::query()->count();

    $this->seed(CurrencySeeder::class);
    $this->seed(CountrySeeder::class);

    expect(Currency::query()->count())->toBe($initialCurrencyCount)
        ->and(Country::query()->count())->toBe($initialCountryCount)
        ->and($initialCurrencyCount)->toBeGreaterThanOrEqual(45)
        ->and($initialCountryCount)->toBeGreaterThanOrEqual(50);
});

it('enforces read-only access on reference endpoints', function (): void {
    $this->postJson('/api/v1/reference/currencies', ['code' => 'XYZ'])
        ->assertStatus(405);
});
