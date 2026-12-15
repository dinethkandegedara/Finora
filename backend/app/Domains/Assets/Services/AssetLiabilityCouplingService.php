<?php

declare(strict_types=1);

namespace App\Domains\Assets\Services;

use App\Domains\Assets\Models\Asset;
use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Enums\LiabilityStatus;
use App\Domains\Liabilities\Models\Liability;
use App\Shared\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class AssetLiabilityCouplingService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @return array<string, mixed> */
    public function linkLiability(User $user, Asset $asset, Liability $liability): array
    {
        $liability->update(['linked_asset_id' => $asset->id]);

        $this->auditLogger->record(
            eventType: 'asset.liability_linked',
            userId: $user->id,
            auditableType: Asset::class,
            auditableId: $asset->id,
            newValues: ['liability_id' => $liability->id],
        );

        return $this->equitySummary($asset->refresh());
    }

    public function unlinkLiability(User $user, Asset $asset, Liability $liability): void
    {
        if ($liability->linked_asset_id === $asset->id) {
            $liability->update(['linked_asset_id' => null]);
            $this->auditLogger->record(
                eventType: 'asset.liability_unlinked',
                userId: $user->id,
                auditableType: Asset::class,
                auditableId: $asset->id,
                oldValues: ['liability_id' => $liability->id],
            );
        }
    }

    /** @return array<string, mixed> */
    public function equitySummary(Asset $asset): array
    {
        $asset->loadMissing('linkedLiabilities');

        $ownedVal = BigDecimal::of($asset->current_valuation)
            ->multipliedBy($asset->ownership_percentage)
            ->dividedBy('100', 4, RoundingMode::HalfUp);

        $totalDebt = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $linkedList = [];
        foreach ($asset->linkedLiabilities as $l) {
            if ($l->status === LiabilityStatus::ACTIVE) {
                $totalDebt = $totalDebt->plus($l->principal_outstanding)->toScale(4, RoundingMode::HalfUp);
            }
            $linkedList[] = [
                'id' => $l->id,
                'name' => $l->name,
                'liability_type' => $l->liability_type->value,
                'principal_outstanding' => $l->principal_outstanding,
                'status' => $l->status->value,
            ];
        }

        $netEquity = $ownedVal->minus($totalDebt)->toScale(4, RoundingMode::HalfUp);
        $ltvPct = $ownedVal->isPositive()
            ? $totalDebt->dividedBy($ownedVal, 6, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp)->__toString()
            : '0.00';

        return [
            'asset_id' => $asset->id,
            'currency_code' => $asset->currency_code,
            'owned_valuation' => $ownedVal->__toString(),
            'total_linked_debt' => $totalDebt->__toString(),
            'net_equity' => $netEquity->__toString(),
            'ltv_percent' => $ltvPct,
            'pledge_status' => $asset->pledge_status->value,
            'linked_liabilities' => $linkedList,
        ];
    }
}
