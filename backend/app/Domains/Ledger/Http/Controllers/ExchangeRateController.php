<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Services\ExchangeRateResolverService;
use App\Shared\Http\ApiResponder;
use App\Shared\Money\MoneyMathService;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExchangeRateController
{
    public function __construct(
        private readonly ExchangeRateResolverService $resolver,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = ExchangeRate::query()
            ->where(static function ($q) use ($user): void {
                $q->where('user_id', $user->id)->orWhereNull('user_id');
            })
            ->orderByDesc('rate_date')
            ->orderBy('from_currency_code');

        $from = $request->query('from');
        if (is_string($from) && strlen(trim($from)) === 3) {
            $query->where('from_currency_code', strtoupper(trim($from)));
        }

        $to = $request->query('to');
        if (is_string($to) && strlen(trim($to)) === 3) {
            $query->where('to_currency_code', strtoupper(trim($to)));
        }

        $items = $query->limit(100)->get()->map(static fn (ExchangeRate $rate): array => [
            'id' => $rate->id,
            'from_currency_code' => $rate->from_currency_code,
            'to_currency_code' => $rate->to_currency_code,
            'rate' => $rate->rate,
            'rate_date' => $rate->rate_date,
            'source' => $rate->source,
            'is_user_override' => $rate->user_id !== null,
        ])->values()->all();

        return ApiResponder::ok($items, ['count' => count($items)]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{from_currency_code: string, to_currency_code: string, rate: string, rate_date: string} $validated */
        $validated = $request->validate([
            'from_currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')->where('is_active', true)],
            'to_currency_code' => ['required', 'string', 'size:3', 'different:from_currency_code', Rule::exists('currencies', 'code')->where('is_active', true)],
            'rate' => ['required', 'string', 'max:30'],
            'rate_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $normalizedRate = MoneyMathService::normalizeDecimal($validated['rate'], 10);
        if (! BigDecimal::of($normalizedRate)->isPositive()) {
            return ApiResponder::error(
                'VALIDATION_FAILED',
                'Exchange rate must be strictly greater than zero.',
                422,
                ['rate' => ['Exchange rate must be strictly greater than zero.']],
            );
        }

        $record = ExchangeRate::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'from_currency_code' => strtoupper($validated['from_currency_code']),
                'to_currency_code' => strtoupper($validated['to_currency_code']),
                'rate_date' => $validated['rate_date'],
            ],
            [
                'rate' => $normalizedRate,
                'source' => 'manual',
            ],
        );

        return ApiResponder::created([
            'id' => $record->id,
            'from_currency_code' => $record->from_currency_code,
            'to_currency_code' => $record->to_currency_code,
            'rate' => $record->rate,
            'rate_date' => $record->rate_date,
            'source' => $record->source,
            'is_user_override' => true,
        ]);
    }

    public function resolve(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{from: string, to: string, date: string} $validated */
        $validated = $request->validate([
            'from' => ['required', 'string', 'size:3'],
            'to' => ['required', 'string', 'size:3'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $result = $this->resolver->resolve(
            $user->id,
            $validated['from'],
            $validated['to'],
            $validated['date'],
        );

        return ApiResponder::ok([
            'from_currency_code' => $result->fromCurrency,
            'to_currency_code' => $result->toCurrency,
            'rate' => $result->rate,
            'rate_date' => $result->rateDate,
            'source' => $result->source,
            'is_inverse' => $result->isInverse,
        ]);
    }
}
