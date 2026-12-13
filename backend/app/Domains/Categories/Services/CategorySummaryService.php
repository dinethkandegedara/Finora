<?php

declare(strict_types=1);

namespace App\Domains\Categories\Services;

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Enums\NormalBalance;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CategorySummaryService
{
    /**
     * @return array{
     *     domain_type: string,
     *     base_currency_code: string,
     *     date_from: string,
     *     date_to: string,
     *     domain_total_base: string,
     *     prior_domain_total_base: string|null,
     *     categories: list<array<string, mixed>>
     * }
     */
    public function getTreeSummary(
        User $user,
        CategoryDomainType $domain,
        string $dateFrom,
        string $dateTo,
        bool $includePriorComparison = false,
    ): array {
        $baseCurrencyRaw = $user->financialProfile()->value('base_currency_code');
        $baseCurrencyCode = is_string($baseCurrencyRaw) && strlen($baseCurrencyRaw) === 3 ? $baseCurrencyRaw : 'USD';

        $categories = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('domain_type', $domain->value)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $ledgerIds = $categories->pluck('ledger_account_id')->all();
        $isCreditNormal = $domain->ledgerAccountType()->normalBalance() === NormalBalance::CREDIT;

        $currentTotalsByLedger = $this->aggregatePeriodTotals($user->id, $ledgerIds, $dateFrom, $dateTo, $isCreditNormal);

        $priorTotalsByLedger = [];
        if ($includePriorComparison) {
            $from = Carbon::parse($dateFrom)->startOfDay();
            $to = Carbon::parse($dateTo)->startOfDay();
            $spanDays = max(1, (int) $from->diffInDays($to) + 1);
            $priorTo = $from->copy()->subDay();
            $priorFrom = $priorTo->copy()->subDays($spanDays - 1);

            $priorTotalsByLedger = $this->aggregatePeriodTotals(
                $user->id,
                $ledgerIds,
                $priorFrom->toDateString(),
                $priorTo->toDateString(),
                $isCreditNormal,
            );
        }

        /** @var array<int, Category> $byId */
        $byId = [];
        /** @var array<int, list<int>> $childrenMap */
        $childrenMap = [];
        /** @var list<int> $rootIds */
        $rootIds = [];

        foreach ($categories as $cat) {
            $byId[$cat->id] = $cat;
        }
        foreach ($categories as $cat) {
            if ($cat->parent_id !== null && isset($byId[$cat->parent_id])) {
                $childrenMap[$cat->parent_id][] = $cat->id;
            } else {
                $rootIds[] = $cat->id;
            }
        }

        // First pass: bottom-up rollup of BigDecimal totals
        /** @var array<int, BigDecimal> $rolledCurrent */
        $rolledCurrent = [];
        /** @var array<int, BigDecimal> $rolledPrior */
        $rolledPrior = [];

        $computeRollup = function (int $catId) use (
            &$computeRollup,
            $byId,
            $childrenMap,
            $currentTotalsByLedger,
            $priorTotalsByLedger,
            &$rolledCurrent,
            &$rolledPrior,
        ): void {
            $cat = $byId[$catId];
            $curSum = $currentTotalsByLedger[$cat->ledger_account_id] ?? BigDecimal::zero();
            $priSum = $priorTotalsByLedger[$cat->ledger_account_id] ?? BigDecimal::zero();

            foreach ($childrenMap[$catId] ?? [] as $childId) {
                $computeRollup($childId);
                $curSum = $curSum->plus($rolledCurrent[$childId]);
                $priSum = $priSum->plus($rolledPrior[$childId]);
            }

            $rolledCurrent[$catId] = $curSum;
            $rolledPrior[$catId] = $priSum;
        };

        $domainTotal = BigDecimal::zero();
        $priorDomainTotal = BigDecimal::zero();
        foreach ($rootIds as $rootId) {
            $computeRollup($rootId);
            $domainTotal = $domainTotal->plus($rolledCurrent[$rootId]);
            $priorDomainTotal = $priorDomainTotal->plus($rolledPrior[$rootId]);
        }

        // Second pass: serialize with share_of_domain_percent and delta_percent
        $buildNode = function (int $catId) use (
            &$buildNode,
            $byId,
            $childrenMap,
            $currentTotalsByLedger,
            $rolledCurrent,
            $rolledPrior,
            $domainTotal,
            $includePriorComparison,
        ): array {
            $cat = $byId[$catId];
            $direct = $currentTotalsByLedger[$cat->ledger_account_id] ?? BigDecimal::zero();
            $rolled = $rolledCurrent[$catId];
            $priorRolled = $rolledPrior[$catId];

            $sharePct = null;
            if (! $domainTotal->isZero()) {
                $sharePct = (string) $rolled
                    ->multipliedBy(100)
                    ->dividedBy($domainTotal, 2, RoundingMode::HalfUp);
            }

            $deltaPct = null;
            if ($includePriorComparison && ! $priorRolled->isZero()) {
                $deltaPct = (string) $rolled
                    ->minus($priorRolled)
                    ->multipliedBy(100)
                    ->dividedBy($priorRolled, 2, RoundingMode::HalfUp);
            }

            $kids = [];
            foreach ($childrenMap[$catId] ?? [] as $childId) {
                $kids[] = $buildNode($childId);
            }

            return [
                'id' => $cat->id,
                'name' => $cat->name,
                'slug' => $cat->slug,
                'icon_key' => $cat->icon_key,
                'color_token' => $cat->color_token,
                'depth' => $cat->depth,
                'is_archived' => $cat->is_archived,
                'direct_base_total' => (string) $direct->toScale(4, RoundingMode::HalfUp),
                'rolled_up_base_total' => (string) $rolled->toScale(4, RoundingMode::HalfUp),
                'share_of_domain_percent' => $sharePct,
                'prior_period_total' => $includePriorComparison
                    ? (string) $priorRolled->toScale(4, RoundingMode::HalfUp)
                    : null,
                'delta_percent' => $deltaPct,
                'children' => $kids,
            ];
        };

        $tree = [];
        foreach ($rootIds as $rootId) {
            $tree[] = $buildNode($rootId);
        }

        return [
            'domain_type' => $domain->value,
            'base_currency_code' => $baseCurrencyCode,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'domain_total_base' => (string) $domainTotal->toScale(4, RoundingMode::HalfUp),
            'prior_domain_total_base' => $includePriorComparison
                ? (string) $priorDomainTotal->toScale(4, RoundingMode::HalfUp)
                : null,
            'categories' => $tree,
        ];
    }

    /**
     * @param  list<int>  $ledgerIds
     * @return array<int, BigDecimal>
     */
    private function aggregatePeriodTotals(
        int $userId,
        array $ledgerIds,
        string $dateFrom,
        string $dateTo,
        bool $isCreditNormal,
    ): array {
        if ($ledgerIds === []) {
            return [];
        }

        $rows = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.user_id', $userId)
            ->whereIn('journal_lines.ledger_account_id', $ledgerIds)
            ->whereDate('journal_entries.entry_date', '>=', $dateFrom)
            ->whereDate('journal_entries.entry_date', '<=', $dateTo)
            ->groupBy('journal_lines.ledger_account_id')
            ->selectRaw('journal_lines.ledger_account_id as ledger_account_id, COALESCE(SUM(journal_lines.debit_base_amount), 0) as sum_debit, COALESCE(SUM(journal_lines.credit_base_amount), 0) as sum_credit')
            ->get();

        /** @var array<int, BigDecimal> $totals */
        $totals = [];
        foreach ($rows as $row) {
            $d = BigDecimal::of((string) $row->sum_debit);
            $c = BigDecimal::of((string) $row->sum_credit);
            $totals[(int) $row->ledger_account_id] = $isCreditNormal ? $c->minus($d) : $d->minus($c);
        }

        return $totals;
    }
}
