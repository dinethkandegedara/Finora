<?php

declare(strict_types=1);

namespace App\Domains\Planning\Services;

use App\Domains\Identity\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

final class PurchaseAffordabilityService
{
    public function __construct(
        private readonly CashFlowProjectionService $cashFlowService,
        private readonly SafetyMarginService $safetyMarginService,
    ) {}

    /**
     * Evaluate whether a cash or financed purchase is affordable without breaching liquidity safety rules.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function analyze(User $user, array $data): array
    {
        $itemName = (string) ($data['item_name'] ?? 'Planned Purchase');
        $price = BigDecimal::of((string) $data['purchase_price'])->toScale(4, RoundingMode::HalfUp);
        $purchaseDate = (string) ($data['purchase_date'] ?? CarbonImmutable::today()->format('Y-m-d'));
        $mode = (string) ($data['payment_mode'] ?? 'cash');

        $rule = $this->safetyMarginService->getOrCreateRule($user);
        $safetyFloor = BigDecimal::of($rule->min_liquid_balance_base)->toScale(4, RoundingMode::HalfUp);

        $baseline = $this->cashFlowService->project($user, 'daily', 90);

        /** @var list<array{date: string, direction: string, amount: string}> $adjustments */
        $adjustments = [];
        if ($mode === 'financed') {
            $down = BigDecimal::of((string) ($data['down_payment'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
            if ($down->isPositive()) {
                $adjustments[] = ['date' => $purchaseDate, 'direction' => 'outflow', 'amount' => $down->__toString()];
            }
            $monthly = BigDecimal::of((string) ($data['monthly_installment'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
            $term = max(1, min(36, (int) ($data['term_months'] ?? 12)));
            $startDt = CarbonImmutable::createFromFormat('!Y-m-d', $purchaseDate, 'UTC') ?? CarbonImmutable::today();
            for ($m = 1; $m <= min(3, $term); $m++) {
                if ($monthly->isPositive()) {
                    $adjustments[] = [
                        'date' => $startDt->addMonths($m)->format('Y-m-d'),
                        'direction' => 'outflow',
                        'amount' => $monthly->__toString(),
                    ];
                }
            }
        } else {
            $adjustments[] = ['date' => $purchaseDate, 'direction' => 'outflow', 'amount' => $price->__toString()];
        }

        $postPurchase = $this->cashFlowService->project($user, 'daily', 90, $adjustments);

        $postLowest = BigDecimal::of((string) $postPurchase['lowest_projected_balance_base'])->toScale(4, RoundingMode::HalfUp);
        $causesNegative = $postLowest->isNegative();
        $breachesFloor = $postLowest->isLessThan($safetyFloor);

        if ($causesNegative) {
            $verdict = 'not_affordable';
            $recommendation = "Purchasing {$itemName} will push your projected liquid balance negative.";
        } elseif ($breachesFloor) {
            $verdict = 'tight_margin';
            $recommendation = "You can cover {$itemName}, but it breaches your minimum safety floor of {$safetyFloor}.";
        } else {
            $verdict = 'affordable';
            $recommendation = "{$itemName} fits comfortably within your 90-day cash flow and safety margin.";
        }

        return [
            'item_name' => $itemName,
            'payment_mode' => $mode,
            'purchase_price' => $price->__toString(),
            'base_currency_code' => $baseline['base_currency_code'],
            'verdict' => $verdict,
            'causes_negative_balance' => $causesNegative,
            'breaches_safety_floor' => $breachesFloor,
            'safety_floor_base' => $safetyFloor->__toString(),
            'baseline_lowest_balance_base' => $baseline['lowest_projected_balance_base'],
            'post_purchase_lowest_balance_base' => $postLowest->__toString(),
            'recommendation' => $recommendation,
        ];
    }
}
