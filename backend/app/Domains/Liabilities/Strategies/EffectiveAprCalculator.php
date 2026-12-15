<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Strategies;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Deterministic Newton-Raphson IRR / Effective APR (EAR) solver for flat-rate loans and leases.
 */
class EffectiveAprCalculator
{
    /**
     * Solves SUM_{k=1..n} (EMI / (1 + r)^k) = P for periodic IRR r,
     * returning monthly/periodic IRR %, Nominal APR %, and Effective Annual Rate (EAR) %.
     *
     * @return array{periodic_irr_percent: string, nominal_apr_percent: string, effective_apr_percent: string}
     */
    public function calculate(string $principal, string $installment, int $termPeriods, int $periodsPerYear = 12): array
    {
        $p = (float) $principal;
        $emi = (float) $installment;

        if ($p <= 0.0 || $emi <= 0.0 || $termPeriods <= 0 || ($emi * $termPeriods) <= $p) {
            return [
                'periodic_irr_percent' => '0.000000',
                'nominal_apr_percent' => '0.00',
                'effective_apr_percent' => '0.00',
            ];
        }

        // Initial guess: approximate periodic rate from total interest
        $totalInterest = ($emi * $termPeriods) - $p;
        $r = max(0.0001, (2.0 * $totalInterest) / ($p * ($termPeriods + 1)));

        for ($iter = 0; $iter < 100; $iter++) {
            $pow = pow(1.0 + $r, -$termPeriods);
            $f = $emi * (1.0 - $pow) / $r - $p;
            $df = $emi * (($termPeriods * $r * pow(1.0 + $r, -$termPeriods - 1)) - (1.0 - $pow)) / ($r * $r);

            if (abs($df) < 1e-18) {
                break;
            }

            $next = $r - ($f / $df);
            if ($next <= 0.0) {
                $next = $r / 2.0;
            }
            if (abs($next - $r) < 1e-13) {
                $r = $next;
                break;
            }
            $r = $next;
        }

        $periodicIrrPct = BigDecimal::of(sprintf('%.12F', $r * 100.0))
            ->toScale(6, RoundingMode::HalfUp);
        $nominalAprPct = BigDecimal::of(sprintf('%.12F', $r * $periodsPerYear * 100.0))
            ->toScale(2, RoundingMode::HalfUp);
        $earPct = BigDecimal::of(sprintf('%.12F', (pow(1.0 + $r, $periodsPerYear) - 1.0) * 100.0))
            ->toScale(2, RoundingMode::HalfUp);

        return [
            'periodic_irr_percent' => $periodicIrrPct->__toString(),
            'nominal_apr_percent' => $nominalAprPct->__toString(),
            'effective_apr_percent' => $earPct->__toString(),
        ];
    }
}
