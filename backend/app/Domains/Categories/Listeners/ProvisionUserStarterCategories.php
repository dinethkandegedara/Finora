<?php

declare(strict_types=1);

namespace App\Domains\Categories\Listeners;

use App\Domains\Categories\Services\DefaultCategoryProvisioner;
use App\Domains\Identity\Events\UserRegistered;

class ProvisionUserStarterCategories
{
    public function __construct(
        private readonly DefaultCategoryProvisioner $provisioner,
    ) {}

    public function handle(UserRegistered $event): void
    {
        $this->provisioner->provisionForUser($event->user);
    }
}
