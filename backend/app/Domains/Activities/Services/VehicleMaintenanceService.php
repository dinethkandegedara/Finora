<?php

declare(strict_types=1);

namespace App\Domains\Activities\Services;

use App\Domains\Activities\Models\Vehicle;
use App\Domains\Activities\Models\VehicleComponentRule;
use App\Domains\Activities\Models\VehicleServiceRecord;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\DTOs\CreateTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\TransactionPostingService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

final class VehicleMaintenanceService
{
    public function __construct(
        private readonly TransactionPostingService $postingService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsertComponentRule(User $user, Vehicle $vehicle, array $data): VehicleComponentRule
    {
        return VehicleComponentRule::query()->updateOrCreate(
            [
                'vehicle_id' => $vehicle->id,
                'component_type' => (string) $data['component_type'],
            ],
            [
                'user_id' => $user->id,
                'interval_km' => isset($data['interval_km'])
                    ? BigDecimal::of((string) $data['interval_km'])->toScale(2, RoundingMode::HalfUp)->__toString()
                    : null,
                'interval_months' => isset($data['interval_months']) ? (int) $data['interval_months'] : null,
                'estimated_replacement_cost' => BigDecimal::of((string) ($data['estimated_replacement_cost'] ?? '0'))
                    ->toScale(4, RoundingMode::HalfUp)
                    ->__toString(),
                'last_serviced_km' => isset($data['last_serviced_km'])
                    ? BigDecimal::of((string) $data['last_serviced_km'])->toScale(2, RoundingMode::HalfUp)->__toString()
                    : $vehicle->current_odometer_km,
                'last_serviced_date' => isset($data['last_serviced_date']) ? (string) $data['last_serviced_date'] : null,
            ],
        );
    }

    /**
     * Record a vehicle service, optionally post an EXPENSE transaction, and auto-reset matching component wear rule.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordService(User $user, Vehicle $vehicle, array $data): VehicleServiceRecord
    {
        return DB::transaction(function () use ($user, $vehicle, $data): VehicleServiceRecord {
            $serviceType = (string) $data['service_type'];
            $serviceDate = (string) $data['service_date'];
            $cost = BigDecimal::of((string) ($data['cost_amount'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
            $odo = isset($data['odometer_km'])
                ? BigDecimal::of((string) $data['odometer_km'])->toScale(2, RoundingMode::HalfUp)
                : BigDecimal::of($vehicle->current_odometer_km)->toScale(2, RoundingMode::HalfUp);

            $linkedTxId = null;
            if (isset($data['financial_account_id']) && $cost->isPositive()) {
                $tx = $this->postingService->create($user, new CreateTransactionDto(
                    transactionType: TransactionType::EXPENSE,
                    financialAccountId: (int) $data['financial_account_id'],
                    transactionDate: $serviceDate,
                    amount: $cost->__toString(),
                    description: "{$vehicle->name}: ".str_replace('_', ' ', $serviceType),
                    categoryId: isset($data['category_id']) ? (int) $data['category_id'] : null,
                    notes: isset($data['notes']) ? (string) $data['notes'] : null,
                ));
                $linkedTxId = $tx->id;
            }

            $record = VehicleServiceRecord::query()->create([
                'user_id' => $user->id,
                'vehicle_id' => $vehicle->id,
                'service_type' => $serviceType,
                'service_date' => $serviceDate,
                'odometer_km' => $odo->__toString(),
                'cost_amount' => $cost->__toString(),
                'service_provider' => isset($data['service_provider']) ? (string) $data['service_provider'] : null,
                'linked_transaction_id' => $linkedTxId,
                'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
            ]);

            if ($odo->isGreaterThan(BigDecimal::of($vehicle->current_odometer_km))) {
                $vehicle->current_odometer_km = $odo->__toString();
                $vehicle->save();
            }

            // Reset matching component wear rule if present
            VehicleComponentRule::query()
                ->where('vehicle_id', $vehicle->id)
                ->where('component_type', $serviceType)
                ->update([
                    'last_serviced_km' => $odo->__toString(),
                    'last_serviced_date' => $serviceDate,
                ]);

            return $record;
        });
    }

    /**
     * Compute component wear percentages & remaining km for all configured rules on a vehicle.
     *
     * @return list<array<string, mixed>>
     */
    public function getComponentHealth(Vehicle $vehicle): array
    {
        $currentOdo = BigDecimal::of($vehicle->current_odometer_km)->toScale(2, RoundingMode::HalfUp);
        $rules = VehicleComponentRule::query()
            ->where('vehicle_id', $vehicle->id)
            ->orderBy('component_type')
            ->get();

        $items = [];
        foreach ($rules as $rule) {
            $lastKm = BigDecimal::of($rule->last_serviced_km)->toScale(2, RoundingMode::HalfUp);
            $usedKm = $currentOdo->minus($lastKm);
            if ($usedKm->isNegative()) {
                $usedKm = BigDecimal::zero()->toScale(2, RoundingMode::HalfUp);
            }

            $wearPct = 0.0;
            $remainingKm = null;
            if ($rule->interval_km !== null && BigDecimal::of($rule->interval_km)->isPositive()) {
                $interval = BigDecimal::of($rule->interval_km);
                $wearPct = $usedKm->multipliedBy(100)->dividedBy($interval, 2, RoundingMode::HalfUp)->toFloat();
                $rem = $interval->minus($usedKm)->toScale(2, RoundingMode::HalfUp);
                $remainingKm = $rem->isNegative() ? '0.00' : $rem->__toString();
            }

            $status = $wearPct >= 100.0 ? 'overdue' : ($wearPct >= 80.0 ? 'due_soon' : 'healthy');

            $items[] = [
                'id' => $rule->id,
                'component_type' => $rule->component_type,
                'interval_km' => $rule->interval_km,
                'last_serviced_km' => $rule->last_serviced_km,
                'last_serviced_date' => $rule->last_serviced_date,
                'used_km' => $usedKm->toScale(2, RoundingMode::HalfUp)->__toString(),
                'remaining_km' => $remainingKm,
                'wear_percent' => min(100.0, $wearPct),
                'estimated_replacement_cost' => $rule->estimated_replacement_cost,
                'status' => $status,
            ];
        }

        return $items;
    }
}
