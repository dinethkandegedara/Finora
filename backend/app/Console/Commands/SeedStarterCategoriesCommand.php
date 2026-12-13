<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Categories\Services\DefaultCategoryProvisioner;
use App\Domains\Identity\Models\User;
use Illuminate\Console\Command;

class SeedStarterCategoriesCommand extends Command
{
    protected $signature = 'finora:seed-starter-categories {--user= : Optional specific user ID}';

    protected $description = 'Idempotently backfill starter categories for existing users';

    public function handle(DefaultCategoryProvisioner $provisioner): int
    {
        $userId = $this->option('user');
        $query = User::query();

        if (is_string($userId) && ctype_digit($userId)) {
            $query->where('id', (int) $userId);
        }

        $totalCreated = 0;
        $userCount = 0;

        foreach ($query->cursor() as $user) {
            $created = $provisioner->provisionForUser($user);
            $totalCreated += $created;
            $userCount++;
        }

        $this->info(sprintf('Processed %d user(s); provisioned %d starter categories.', $userCount, $totalCreated));

        return self::SUCCESS;
    }
}
