<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GoldPawnRedeemed
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $userId,
        public readonly int $pawnPledgeId,
        public readonly int $liabilityId,
        public readonly ?int $linkedAssetId,
        public readonly string $redeemedAt,
    ) {}
}
