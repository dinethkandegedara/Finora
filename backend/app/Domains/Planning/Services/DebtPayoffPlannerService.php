<?php

declare(strict_types=1);

namespace App\Domains\Planning\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Enums\LiabilityStatus;
use App\Domains\Liabilities\Models\Liability;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

final class DebtPayoffPlannerService
{
    /**
     * Pure read-only Avalanche vs Snowball debt payoff simulation.
     *
     * @return array<string, mixed>
     */
    public function compareStrategies(User $user, string $extraMonthlyPayment = '0.0000'): array
    {
        $profile = $user->financialProfile;
        $baseCurrency = $profile !== null ? $profile->base_currency_code : 'USD';
        $extra = BigDecimal::of($extraMonthlyPayment)->toScale(4, RoundingMode::HalfUp);
        if ($extra->isNegative()) {
            $extra = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        }

        $liabilities = Liability::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('status', LiabilityStatus::ACTIVE->value)
            ->where('principal_outstanding', '>', 0)
            ->get();

        if ($liabilities->isEmpty()) {
            return [
                'base_currency_code' => $baseCurrency,
                'extra_monthly_payment' => $extra->__toString(),
                'active_debt_count' => 0,
                'avalanche' => $this->emptyResult(),
                'snowball' => $this->emptyResult(),
                'interest_saved_by_avalanche' => '0.0000',
                'months_saved_by_avalanche' => 0,
            ];
        }

        $debts = [];
        foreach ($liabilities as $l) {
            $bal = BigDecimal::of($l->principal_outstanding)->toScale(4, RoundingMode::HalfUp);
            $annualRate = BigDecimal::of($l->interest_rate)->toScale(6, RoundingMode::HalfUp);
            // Default minimum monthly payment: max(2% of principal, monthly interest + 1% of principal)
            $monthlyRate = $annualRate->dividedBy(1200, 8, RoundingMode::HalfUp);
            $minPay = $bal->multipliedBy('0.03')->toScale(4, RoundingMode::HalfUp);
            if ($minPay->isLessThan(BigDecimal::of('25.0000'))) {
                $minPay = $bal->isLessThan(BigDecimal::of('25.0000')) ? $bal : BigDecimal::of('25.0000');
            }

            $debts[] = [
                'id' => $l->id,
                'name' => $l->name,
                'balance' => $bal,
                'monthly_rate' => $monthlyRate,
                'annual_rate' => $annualRate,
                'min_payment' => $minPay,
            ];
        }

        $avalanche = $this->simulate($debts, $extra, 'avalanche');
        $snowball = $this->simulate($debts, $extra, 'snowball');

        $interestDiff = BigDecimal::of((string) $snowball['total_interest_paid'])
            ->minus(BigDecimal::of((string) $avalanche['total_interest_paid']))
            ->toScale(4, RoundingMode::HalfUp);

        return [
            'base_currency_code' => $baseCurrency,
            'extra_monthly_payment' => $extra->__toString(),
            'active_debt_count' => count($debts),
            'avalanche' => $avalanche,
            'snowball' => $snowball,
            'interest_saved_by_avalanche' => $interestDiff->__toString(),
            'months_saved_by_avalanche' => (int) $snowball['months_to_debt_free'] - (int) $avalanche['months_to_debt_free'],
        ];
    }

    /**
     * @param  list<array{id: int, name: string, balance: BigDecimal, monthly_rate: BigDecimal, annual_rate: BigDecimal, min_payment: BigDecimal}>  $debts
     * @return array<string, mixed>
     */
    private function simulate(array $debts, BigDecimal $extraMonthly, string $strategy): array
    {
        $state = [];
        foreach ($debts as $d) {
            $state[] = [
                'id' => $d['id'],
                'name' => $d['name'],
                'balance' => $d['balance'],
                'monthly_rate' => $d['monthly_rate'],
                'annual_rate' => $d['annual_rate'],
                'min_payment' => $d['min_payment'],
                'paid_off_month' => null,
            ];
        }

        $totalInterest = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $payoffOrder = [];
        $month = 0;
        $maxMonths = 360;

        while ($month < $maxMonths) {
            $activeIndices = [];
            foreach ($state as $idx => $item) {
                if ($item['balance']->isPositive()) {
                    $activeIndices[] = $idx;
                }
            }
            if ($activeIndices === []) {
                break;
            }

            $month++;

            // 1. Accrue monthly interest and apply minimum payments
            $availableExtra = $extraMonthly;
            foreach ($activeIndices as $idx) {
                $interest = $state[$idx]['balance']
                    ->multipliedBy($state[$idx]['monthly_rate'])
                    ->toScale(4, RoundingMode::HalfUp);
                $totalInterest = $totalInterest->plus($interest);
                $owed = $state[$idx]['balance']->plus($interest);

                $payment = $state[$idx]['min_payment'];
                if ($payment->isGreaterThanOrEqualTo($owed)) {
                    $leftover = $payment->minus($owed);
                    $availableExtra = $availableExtra->plus($leftover);
                    $state[$idx]['balance'] = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
                    $state[$idx]['paid_off_month'] = $month;
                    $payoffOrder[] = [
                        'liability_id' => $state[$idx]['id'],
                        'name' => $state[$idx]['name'],
                        'paid_off_month' => $month,
                    ];
                } else {
                    $state[$idx]['balance'] = $owed->minus($payment)->toScale(4, RoundingMode::HalfUp);
                }
            }

            // 2. Roll extra payment + freed minimums into priority target
            if ($availableExtra->isPositive()) {
                $remainingActive = array_values(array_filter(
                    $activeIndices,
                    static fn (int $idx): bool => $state[$idx]['balance']->isPositive(),
                ));

                usort($remainingActive, static function (int $a, int $b) use ($state, $strategy): int {
                    if ($strategy === 'avalanche') {
                        return $state[$b]['annual_rate']->compareTo($state[$a]['annual_rate']);
                    }

                    return $state[$a]['balance']->compareTo($state[$b]['balance']);
                });

                foreach ($remainingActive as $idx) {
                    if (! $availableExtra->isPositive()) {
                        break;
                    }
                    $bal = $state[$idx]['balance'];
                    if ($availableExtra->isGreaterThanOrEqualTo($bal)) {
                        $availableExtra = $availableExtra->minus($bal);
                        $state[$idx]['balance'] = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
                        $state[$idx]['paid_off_month'] = $month;
                        $payoffOrder[] = [
                            'liability_id' => $state[$idx]['id'],
                            'name' => $state[$idx]['name'],
                            'paid_off_month' => $month,
                        ];
                    } else {
                        $state[$idx]['balance'] = $bal->minus($availableExtra)->toScale(4, RoundingMode::HalfUp);
                        $availableExtra = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
                    }
                }
            }
        }

        $debtFreeDate = CarbonImmutable::today()->addMonths($month)->format('Y-m-d');

        return [
            'strategy' => $strategy,
            'months_to_debt_free' => $month,
            'debt_free_date' => $debtFreeDate,
            'total_interest_paid' => $totalInterest->toScale(4, RoundingMode::HalfUp)->__toString(),
            'payoff_order' => $payoffOrder,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyResult(): array
    {
        return [
            'months_to_debt_free' => 0,
            'debt_free_date' => CarbonImmutable::today()->format('Y-m-d'),
            'total_interest_paid' => '0.0000',
            'payoff_order' => [],
        ];
    }
}
