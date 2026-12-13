<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Listeners;

use App\Domains\Identity\Events\UserRegistered;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;

class ProvisionUserSystemLedgerAccounts
{
    public function __construct(
        private readonly SystemLedgerProvisioner $provisioner,
    ) {}

    public function handle(UserRegistered $event): void
    {
        $this->provisioner->provisionForUser($event->user);
    }
}
