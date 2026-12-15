<?php

declare(strict_types=1);

namespace App\Domains\Assets\Services;

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Assets\Enums\AssetStatus;
use App\Domains\Assets\Enums\PledgeStatus;
use App\Domains\Assets\Models\Asset;
use App\Domains\Assets\Models\NetWorthSnapshot;
use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Enums\LiabilityStatus;
use App\Domains\Liabilities\Enums\ReceivableStatus;
use App\Domains\Liabilities\Models\DebtReceivable;
use App\Domains\Liabilities\Models\Liability;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

class NetWorthEngineService
{
    /**
     * Strictly partitioned, deduplicated Net Worth & Liquid Net Worth statement.
     *
     * @return array<string, mixed>
     */
    public function calculateCurrent(User $user): array
    {
        $profile = $user->financialProfile;
        $baseCurrency = $profile !== null ? $profile->base_currency_code : 'USD';

        $liquidAccounts = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $creditCardDebt = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);

        $accounts = FinancialAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('is_archived', false)
            ->where('include_in_net_worth', true)
            ->get();

        foreach ($accounts as $acc) {
            $bal = BigDecimal::of($acc->current_balance)->toScale(4, RoundingMode::HalfUp);
            if ($acc->account_type === AccountType::CREDIT_CARD) {
                // Credit card owed balance is a liability (never double-counted as an asset)
                if ($bal->isNegative()) {
                    $creditCardDebt = $creditCardDebt->plus($bal->abs())->toScale(4, RoundingMode::HalfUp);
                } elseif ($bal->isPositive()) {
                    $liquidAccounts = $liquidAccounts->plus($bal)->toScale(4, RoundingMode::HalfUp);
                }
            } else {
                $liquidAccounts = $liquidAccounts->plus($bal)->toScale(4, RoundingMode::HalfUp);
            }
        }

        $investments = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $physicalAssets = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $liquidUnpledgedAssets = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);

        $assets = Asset::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('status', AssetStatus::ACTIVE->value)
            ->get();

        foreach ($assets as $asset) {
            $owned = BigDecimal::of($asset->current_valuation)
                ->multipliedBy($asset->ownership_percentage)
                ->dividedBy('100', 4, RoundingMode::HalfUp);

            if ($asset->asset_type->isInvestmentSecurity()) {
                $investments = $investments->plus($owned)->toScale(4, RoundingMode::HalfUp);
            } else {
                $physicalAssets = $physicalAssets->plus($owned)->toScale(4, RoundingMode::HalfUp);
            }

            // Only unpledged liquid assets count toward Liquid Net Worth!
            if ($asset->is_liquid && $asset->pledge_status === PledgeStatus::FREE) {
                $liquidUnpledgedAssets = $liquidUnpledgedAssets->plus($owned)->toScale(4, RoundingMode::HalfUp);
            }
        }

        $receivables = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $recvRows = DebtReceivable::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->whereIn('status', [ReceivableStatus::ACTIVE->value, ReceivableStatus::PARTIAL->value])
            ->get(['principal_outstanding']);

        foreach ($recvRows as $r) {
            $receivables = $receivables->plus($r->principal_outstanding)->toScale(4, RoundingMode::HalfUp);
        }

        $liabilitiesPrincipal = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $liabRows = Liability::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('status', LiabilityStatus::ACTIVE->value)
            ->get(['principal_outstanding']);

        foreach ($liabRows as $l) {
            $liabilitiesPrincipal = $liabilitiesPrincipal->plus($l->principal_outstanding)->toScale(4, RoundingMode::HalfUp);
        }

        $totalAssets = $liquidAccounts->plus($investments)->plus($physicalAssets)->plus($receivables)->toScale(4, RoundingMode::HalfUp);
        $totalLiabilities = $liabilitiesPrincipal->plus($creditCardDebt)->toScale(4, RoundingMode::HalfUp);
        $netWorth = $totalAssets->minus($totalLiabilities)->toScale(4, RoundingMode::HalfUp);
        $liquidNetWorth = $liquidAccounts->plus($liquidUnpledgedAssets)->minus($totalLiabilities)->toScale(4, RoundingMode::HalfUp);

        $debtToAssetRatio = $totalAssets->isPositive()
            ? $totalLiabilities->dividedBy($totalAssets, 6, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp)->__toString()
            : '0.00';

        return [
            'as_of_date' => Carbon::today()->toDateString(),
            'base_currency_code' => $baseCurrency,
            'liquid_accounts_base' => $liquidAccounts->__toString(),
            'investments_base' => $investments->__toString(),
            'physical_assets_base' => $physicalAssets->__toString(),
            'receivables_base' => $receivables->__toString(),
            'total_assets_base' => $totalAssets->__toString(),
            'total_liabilities_base' => $totalLiabilities->__toString(),
            'net_worth_base' => $netWorth->__toString(),
            'liquid_net_worth_base' => $liquidNetWorth->__toString(),
            'debt_to_asset_ratio_percent' => $debtToAssetRatio,
        ];
    }

    public function captureSnapshot(User $user, ?string $snapshotDate = null): NetWorthSnapshot
    {
        $data = $this->calculateCurrent($user);
        $date = $snapshotDate ?? (string) $data['as_of_date'];

        return NetWorthSnapshot::query()->withoutTenantScope()->updateOrCreate(
            ['user_id' => $user->id, 'snapshot_date' => $date],
            [
                'base_currency_code' => (string) $data['base_currency_code'],
                'liquid_accounts_base' => (string) $data['liquid_accounts_base'],
                'investments_base' => (string) $data['investments_base'],
                'physical_assets_base' => (string) $data['physical_assets_base'],
                'receivables_base' => (string) $data['receivables_base'],
                'total_assets_base' => (string) $data['total_assets_base'],
                'total_liabilities_base' => (string) $data['total_liabilities_base'],
                'net_worth_base' => (string) $data['net_worth_base'],
                'liquid_net_worth_base' => (string) $data['liquid_net_worth_base'],
                'breakdown_json' => $data,
            ],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function history(User $user, int $limit = 24): array
    {
        $snaps = NetWorthSnapshot::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderByDesc('snapshot_date')
            ->limit(max(1, min(120, $limit)))
            ->get()
            ->reverse()
            ->values();

        return $snaps->map(static fn (NetWorthSnapshot $s): array => [
            'snapshot_date' => $s->snapshot_date->toDateString(),
            'base_currency_code' => $s->base_currency_code,
            'total_assets_base' => $s->total_assets_base,
            'total_liabilities_base' => $s->total_liabilities_base,
            'net_worth_base' => $s->net_worth_base,
            'liquid_net_worth_base' => $s->liquid_net_worth_base,
        ])->all();
    }
}
