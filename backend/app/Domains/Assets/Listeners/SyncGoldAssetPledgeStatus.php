<?php

declare(strict_types=1);

namespace App\Domains\Assets\Listeners;

use App\Domains\Assets\Enums\PledgeStatus;
use App\Domains\Assets\Models\Asset;
use App\Domains\Liabilities\Events\GoldPawnCreated;
use App\Domains\Liabilities\Events\GoldPawnRedeemed;

class SyncGoldAssetPledgeStatus
{
    public function handleCreated(GoldPawnCreated $event): void
    {
        if ($event->linkedAssetId === null) {
            return;
        }

        Asset::query()
            ->withoutTenantScope()
            ->where('user_id', $event->userId)
            ->where('id', $event->linkedAssetId)
            ->update(['pledge_status' => PledgeStatus::PLEDGED->value]);
    }

    public function handleRedeemed(GoldPawnRedeemed $event): void
    {
        if ($event->linkedAssetId === null) {
            return;
        }

        Asset::query()
            ->withoutTenantScope()
            ->where('user_id', $event->userId)
            ->where('id', $event->linkedAssetId)
            ->update(['pledge_status' => PledgeStatus::FREE->value]);
    }
}
