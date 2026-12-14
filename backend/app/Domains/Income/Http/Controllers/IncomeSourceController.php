<?php

declare(strict_types=1);

namespace App\Domains\Income\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Income\Enums\IncomeStabilityType;
use App\Domains\Income\Enums\PayCadence;
use App\Domains\Income\Http\Requests\StoreIncomeSourceRequest;
use App\Domains\Income\Http\Requests\UpdateIncomeSourceRequest;
use App\Domains\Income\Http\Resources\IncomeSourceResource;
use App\Domains\Income\Models\IncomeSource;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class IncomeSourceController
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = IncomeSource::query()
            ->withoutTenantScope()
            ->with(['defaultFinancialAccount', 'defaultCategory'])
            ->withCount('records')
            ->where('user_id', $user->id)
            ->orderByDesc('is_active')
            ->orderBy('name');

        if (! $request->boolean('include_inactive', true)) {
            $query->where('is_active', true);
        }

        if (is_string($request->query('income_type')) && $request->query('income_type') !== '') {
            $query->where('income_type', $request->query('income_type'));
        }

        $sources = $query->get();

        return ApiResponder::ok(IncomeSourceResource::collection($sources)->resolve());
    }

    public function store(StoreIncomeSourceRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validated();

        $source = IncomeSource::query()->create([
            'user_id' => $user->id,
            'name' => (string) $v['name'],
            'income_type' => (string) $v['income_type'],
            'stability_type' => (string) ($v['stability_type'] ?? IncomeStabilityType::FIXED->value),
            'pay_cadence' => (string) ($v['pay_cadence'] ?? PayCadence::MONTHLY->value),
            'payer_name' => isset($v['payer_name']) ? (string) $v['payer_name'] : null,
            'default_currency_code' => strtoupper((string) $v['default_currency_code']),
            'default_financial_account_id' => isset($v['default_financial_account_id']) ? (int) $v['default_financial_account_id'] : null,
            'default_category_id' => isset($v['default_category_id']) ? (int) $v['default_category_id'] : null,
            'expected_gross_amount' => isset($v['expected_gross_amount']) ? $this->scale4($v['expected_gross_amount']) : null,
            'expected_net_amount' => isset($v['expected_net_amount']) ? $this->scale4($v['expected_net_amount']) : null,
            'expected_pay_day' => isset($v['expected_pay_day']) ? (int) $v['expected_pay_day'] : null,
            'default_deductions_json' => $v['default_deductions_json'] ?? null,
            'is_active' => array_key_exists('is_active', $v) ? (bool) $v['is_active'] : true,
            'notes' => isset($v['notes']) ? (string) $v['notes'] : null,
        ]);

        $source->load(['defaultFinancialAccount', 'defaultCategory'])->loadCount('records');

        return ApiResponder::created((new IncomeSourceResource($source))->resolve());
    }

    public function show(int $id): JsonResponse
    {
        /** @var IncomeSource|null $source */
        $source = IncomeSource::query()
            ->withoutTenantScope()
            ->with(['defaultFinancialAccount', 'defaultCategory'])
            ->withCount('records')
            ->find($id);

        if ($source === null || Gate::denies('view', $source)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Income source not found.', 404);
        }

        return ApiResponder::ok((new IncomeSourceResource($source))->resolve());
    }

    public function update(UpdateIncomeSourceRequest $request, int $id): JsonResponse
    {
        /** @var IncomeSource|null $source */
        $source = IncomeSource::query()->withoutTenantScope()->find($id);
        if ($source === null || Gate::denies('update', $source)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Income source not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validated();

        $nextGross = array_key_exists('expected_gross_amount', $v)
            ? ($v['expected_gross_amount'] !== null ? $this->scale4($v['expected_gross_amount']) : null)
            : $source->expected_gross_amount;
        $nextNet = array_key_exists('expected_net_amount', $v)
            ? ($v['expected_net_amount'] !== null ? $this->scale4($v['expected_net_amount']) : null)
            : $source->expected_net_amount;

        if ($nextGross !== null && $nextNet !== null
            && BigDecimal::of($nextNet)->isGreaterThan(BigDecimal::of($nextGross))) {
            return ApiResponder::error(
                ErrorCode::VALIDATION_FAILED,
                'Expected net amount cannot exceed expected gross amount.',
                422,
                ['expected_net_amount' => ['Expected net amount cannot exceed expected gross amount.']],
            );
        }

        $payload = [];
        foreach ([
            'name', 'income_type', 'stability_type', 'pay_cadence', 'payer_name',
            'default_financial_account_id', 'default_category_id', 'expected_pay_day',
            'default_deductions_json', 'is_active', 'notes',
        ] as $field) {
            if (array_key_exists($field, $v)) {
                $payload[$field] = $v[$field];
            }
        }
        if (array_key_exists('default_currency_code', $v)) {
            $payload['default_currency_code'] = strtoupper((string) $v['default_currency_code']);
        }
        if (array_key_exists('expected_gross_amount', $v)) {
            $payload['expected_gross_amount'] = $nextGross;
        }
        if (array_key_exists('expected_net_amount', $v)) {
            $payload['expected_net_amount'] = $nextNet;
        }

        $source->update($payload);
        $source->refresh()->load(['defaultFinancialAccount', 'defaultCategory'])->loadCount('records');

        return ApiResponder::ok((new IncomeSourceResource($source))->resolve());
    }

    public function destroy(int $id): JsonResponse
    {
        /** @var IncomeSource|null $source */
        $source = IncomeSource::query()
            ->withoutTenantScope()
            ->withCount('records')
            ->find($id);

        if ($source === null || Gate::denies('delete', $source)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Income source not found.', 404);
        }

        if ($source->records_count > 0) {
            $source->update(['is_active' => false]);
            $source->refresh()->load(['defaultFinancialAccount', 'defaultCategory'])->loadCount('records');

            return ApiResponder::ok([
                'action' => 'deactivated',
                'income_source' => (new IncomeSourceResource($source))->resolve(),
            ]);
        }

        $source->delete();

        return ApiResponder::ok([
            'action' => 'deleted',
            'id' => $id,
        ]);
    }

    private function scale4(mixed $value): string
    {
        return BigDecimal::of((string) $value)->toScale(4, RoundingMode::HalfEven)->__toString();
    }
}
