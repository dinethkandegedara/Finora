<?php

declare(strict_types=1);

namespace App\Domains\Reference\Http\Controllers;

use App\Domains\Reference\Models\Country;
use App\Domains\Reference\Models\Currency;
use App\Shared\Http\ApiResponder;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ReferenceController
{
    private const CACHE_TTL_SECONDS = 86400;

    public const CACHE_KEY_CURRENCIES = 'finora:ref:currencies:v1';

    public const CACHE_KEY_COUNTRIES = 'finora:ref:countries:v1';

    public const CACHE_KEY_TIMEZONES = 'finora:ref:timezones:v1';

    public function currencies(Request $request): JsonResponse
    {
        /** @var list<array{code: string, name: string, symbol: string, decimal_digits: int, symbol_position: string}> $catalog */
        $catalog = Cache::remember(
            self::CACHE_KEY_CURRENCIES,
            self::CACHE_TTL_SECONDS,
            static function (): array {
                return Currency::query()
                    ->active()
                    ->orderBy('code')
                    ->get(['code', 'name', 'symbol', 'decimal_digits', 'symbol_position'])
                    ->map(static fn (Currency $currency): array => [
                        'code' => $currency->code,
                        'name' => $currency->name,
                        'symbol' => $currency->symbol,
                        'decimal_digits' => $currency->decimal_digits,
                        'symbol_position' => $currency->symbol_position,
                    ])
                    ->values()
                    ->all();
            },
        );

        $search = $this->normalizeSearch($request);

        if ($search !== '') {
            $catalog = array_values(array_filter(
                $catalog,
                static fn (array $item): bool => str_contains(mb_strtolower($item['code']), $search)
                    || str_contains(mb_strtolower($item['name']), $search)
                    || str_contains(mb_strtolower($item['symbol']), $search),
            ));
        }

        return ApiResponder::ok($catalog, ['count' => count($catalog)]);
    }

    public function countries(Request $request): JsonResponse
    {
        /** @var list<array{code: string, name: string, default_currency_code: string|null, default_fy_start_month: int, default_fy_start_day: int, default_locale: string, default_timezone: string}> $catalog */
        $catalog = Cache::remember(
            self::CACHE_KEY_COUNTRIES,
            self::CACHE_TTL_SECONDS,
            static function (): array {
                return Country::query()
                    ->active()
                    ->orderBy('name')
                    ->get([
                        'code',
                        'name',
                        'default_currency_code',
                        'default_fy_start_month',
                        'default_fy_start_day',
                        'default_locale',
                        'default_timezone',
                    ])
                    ->map(static fn (Country $country): array => [
                        'code' => $country->code,
                        'name' => $country->name,
                        'default_currency_code' => $country->default_currency_code,
                        'default_fy_start_month' => $country->default_fy_start_month,
                        'default_fy_start_day' => $country->default_fy_start_day,
                        'default_locale' => $country->default_locale,
                        'default_timezone' => $country->default_timezone,
                    ])
                    ->values()
                    ->all();
            },
        );

        $search = $this->normalizeSearch($request);

        if ($search !== '') {
            $catalog = array_values(array_filter(
                $catalog,
                static fn (array $item): bool => str_contains(mb_strtolower($item['code']), $search)
                    || str_contains(mb_strtolower($item['name']), $search)
                    || ($item['default_currency_code'] !== null
                        && str_contains(mb_strtolower($item['default_currency_code']), $search)),
            ));
        }

        return ApiResponder::ok($catalog, ['count' => count($catalog)]);
    }

    public function timezones(Request $request): JsonResponse
    {
        /** @var list<array{identifier: string, region: string, utc_offset: string}> $catalog */
        $catalog = Cache::remember(
            self::CACHE_KEY_TIMEZONES,
            self::CACHE_TTL_SECONDS,
            static function (): array {
                $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
                $identifiers = DateTimeZone::listIdentifiers();

                return array_map(
                    static function (string $identifier) use ($now): array {
                        $tz = new DateTimeZone($identifier);
                        $offsetSeconds = $tz->getOffset($now);
                        $sign = $offsetSeconds >= 0 ? '+' : '-';
                        $absSeconds = abs($offsetSeconds);
                        $hours = intdiv($absSeconds, 3600);
                        $minutes = intdiv($absSeconds % 3600, 60);
                        $parts = explode('/', $identifier, 2);

                        return [
                            'identifier' => $identifier,
                            'region' => $parts[0],
                            'utc_offset' => sprintf('UTC%s%02d:%02d', $sign, $hours, $minutes),
                        ];
                    },
                    $identifiers,
                );
            },
        );

        $search = $this->normalizeSearch($request);

        if ($search !== '') {
            $catalog = array_values(array_filter(
                $catalog,
                static fn (array $item): bool => str_contains(mb_strtolower($item['identifier']), $search)
                    || str_contains(mb_strtolower($item['utc_offset']), $search),
            ));
        }

        return ApiResponder::ok($catalog, ['count' => count($catalog)]);
    }

    private function normalizeSearch(Request $request): string
    {
        $raw = $request->query('search');

        if (! is_string($raw)) {
            return '';
        }

        return mb_strtolower(trim(mb_substr($raw, 0, 80)));
    }
}
