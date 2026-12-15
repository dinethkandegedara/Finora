<?php

declare(strict_types=1);

namespace App\Domains\Activities\Http\Controllers;

use App\Domains\Activities\Models\FuelLog;
use App\Domains\Activities\Models\OdometerLog;
use App\Domains\Activities\Models\Vehicle;
use App\Domains\Activities\Services\VehicleMaintenanceService;
use App\Domains\Activities\Services\VehicleReserveCalculatorService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class VehicleController extends Controller
{
    public function __construct(
        private readonly VehicleMaintenanceService $maintenanceService,
        private readonly VehicleReserveCalculatorService $reserveCalculator,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $vehicles = Vehicle::query()
            ->where('user_id', $user->id)
            ->with(['linkedAsset', 'odometerLogs', 'fuelLogs', 'serviceRecords', 'componentRules'])
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $vehicles]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'vehicle_type' => ['required', Rule::in(['motorcycle', 'scooter', 'car', 'van', 'three_wheeler', 'bicycle', 'truck'])],
            'registration_number' => ['nullable', 'string', 'max:40'],
            'make_model' => ['nullable', 'string', 'max:120'],
            'year' => ['nullable', 'integer', 'min:1950', 'max:2100'],
            'currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'current_odometer_km' => ['sometimes', 'numeric', 'min:0'],
            'fuel_type' => ['sometimes', Rule::in(['petrol', 'diesel', 'electric', 'hybrid', 'cng'])],
            'linked_asset_id' => [
                'nullable',
                'integer',
                Rule::exists('assets', 'id')->where('user_id', $user->id),
            ],
        ]);

        $vehicle = Vehicle::query()->create([
            'user_id' => $user->id,
            'name' => (string) $validated['name'],
            'vehicle_type' => (string) $validated['vehicle_type'],
            'registration_number' => isset($validated['registration_number']) ? (string) $validated['registration_number'] : null,
            'make_model' => isset($validated['make_model']) ? (string) $validated['make_model'] : null,
            'year' => isset($validated['year']) ? (int) $validated['year'] : null,
            'currency_code' => strtoupper((string) $validated['currency_code']),
            'current_odometer_km' => BigDecimal::of((string) ($validated['current_odometer_km'] ?? '0'))->toScale(2, RoundingMode::HalfUp)->__toString(),
            'fuel_type' => (string) ($validated['fuel_type'] ?? 'petrol'),
            'linked_asset_id' => isset($validated['linked_asset_id']) ? (int) $validated['linked_asset_id'] : null,
        ]);

        return response()->json(['data' => $vehicle], 201);
    }

    public function show(Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('view', $vehicle);
        $vehicle->load(['linkedAsset', 'odometerLogs', 'fuelLogs', 'serviceRecords', 'componentRules']);

        return response()->json(['data' => $vehicle]);
    }

    public function logOdometer(Request $request, Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('update', $vehicle);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'recorded_date' => ['required', 'date_format:Y-m-d'],
            'odometer_km' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $newOdo = BigDecimal::of((string) $validated['odometer_km'])->toScale(2, RoundingMode::HalfUp);
        $currentOdo = BigDecimal::of($vehicle->current_odometer_km)->toScale(2, RoundingMode::HalfUp);

        if ($newOdo->isLessThan($currentOdo)) {
            throw ValidationException::withMessages([
                'odometer_km' => ["Odometer reading ({$newOdo}) cannot be less than current odometer ({$currentOdo} km)."],
            ]);
        }

        $log = OdometerLog::query()->create([
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'recorded_date' => (string) $validated['recorded_date'],
            'odometer_km' => $newOdo->__toString(),
            'notes' => isset($validated['notes']) ? (string) $validated['notes'] : null,
        ]);

        $vehicle->current_odometer_km = $newOdo->__toString();
        $vehicle->save();

        return response()->json(['data' => $log], 201);
    }

    public function logFuel(Request $request, Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('update', $vehicle);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'fill_date' => ['required', 'date_format:Y-m-d'],
            'odometer_km' => ['required', 'numeric', 'min:0'],
            'liters' => ['required', 'numeric', 'min:0.01'],
            'total_cost' => ['required', 'numeric', 'min:0'],
            'is_full_tank' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $newOdo = BigDecimal::of((string) $validated['odometer_km'])->toScale(2, RoundingMode::HalfUp);
        $currentOdo = BigDecimal::of($vehicle->current_odometer_km)->toScale(2, RoundingMode::HalfUp);

        $log = FuelLog::query()->create([
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'fill_date' => (string) $validated['fill_date'],
            'odometer_km' => $newOdo->__toString(),
            'liters' => BigDecimal::of((string) $validated['liters'])->toScale(3, RoundingMode::HalfUp)->__toString(),
            'total_cost' => BigDecimal::of((string) $validated['total_cost'])->toScale(4, RoundingMode::HalfUp)->__toString(),
            'is_full_tank' => (bool) ($validated['is_full_tank'] ?? true),
            'notes' => isset($validated['notes']) ? (string) $validated['notes'] : null,
        ]);

        if ($newOdo->isGreaterThan($currentOdo)) {
            $vehicle->current_odometer_km = $newOdo->__toString();
            $vehicle->save();
        }

        return response()->json(['data' => $log], 201);
    }

    public function upsertComponentRule(Request $request, Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('update', $vehicle);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'component_type' => ['required', 'string', 'max:40'],
            'interval_km' => ['nullable', 'numeric', 'min:1'],
            'interval_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'estimated_replacement_cost' => ['sometimes', 'numeric', 'min:0'],
            'last_serviced_km' => ['sometimes', 'numeric', 'min:0'],
            'last_serviced_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return response()->json([
            'data' => $this->maintenanceService->upsertComponentRule($user, $vehicle, $validated),
        ], 201);
    }

    public function recordService(Request $request, Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('update', $vehicle);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'service_type' => ['required', 'string', 'max:40'],
            'service_date' => ['required', 'date_format:Y-m-d'],
            'odometer_km' => ['nullable', 'numeric', 'min:0'],
            'cost_amount' => ['required', 'numeric', 'min:0'],
            'service_provider' => ['nullable', 'string', 'max:140'],
            'financial_account_id' => [
                'nullable',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('user_id', $user->id),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json([
            'data' => $this->maintenanceService->recordService($user, $vehicle, $validated),
        ], 201);
    }

    public function reserveCalculator(Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('view', $vehicle);

        return response()->json([
            'data' => $this->reserveCalculator->calculate($vehicle),
        ]);
    }

    public function componentHealth(Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('view', $vehicle);

        return response()->json([
            'data' => $this->maintenanceService->getComponentHealth($vehicle),
        ]);
    }
}
