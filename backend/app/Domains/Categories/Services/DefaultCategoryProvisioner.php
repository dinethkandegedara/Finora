<?php

declare(strict_types=1);

namespace App\Domains\Categories\Services;

use App\Domains\Categories\Data\StarterCategoryCatalog;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\LedgerAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DefaultCategoryProvisioner
{
    /**
     * Idempotently provisions starter categories and linked ledger accounts for a user.
     *
     * @return int Number of newly created categories
     */
    public function provisionForUser(User $user): int
    {
        $baseCurrencyRaw = $user->financialProfile()->value('base_currency_code');
        $baseCurrencyCode = is_string($baseCurrencyRaw) && strlen($baseCurrencyRaw) === 3 ? $baseCurrencyRaw : 'USD';

        return DB::transaction(function () use ($user, $baseCurrencyCode): int {
            $createdCount = 0;
            $sortOrderByDomain = [];

            foreach (StarterCategoryCatalog::definitions() as $def) {
                $domain = $def['domain'];
                $domainKey = $domain->value;
                $sortOrderByDomain[$domainKey] = ($sortOrderByDomain[$domainKey] ?? 0) + 10;

                [$parent, $parentCreated] = $this->firstOrCreateCategory(
                    $user,
                    $domain,
                    $def['name'],
                    $def['slug'],
                    $def['icon_key'],
                    $def['color_token'],
                    null,
                    0,
                    $sortOrderByDomain[$domainKey],
                    $baseCurrencyCode,
                );
                if ($parentCreated) {
                    $createdCount++;
                }

                $childSort = 0;
                foreach ($def['children'] ?? [] as $childDef) {
                    $childSort += 10;
                    [, $childCreated] = $this->firstOrCreateCategory(
                        $user,
                        $domain,
                        $childDef['name'],
                        $childDef['slug'],
                        $childDef['icon_key'],
                        $childDef['color_token'],
                        $parent->id,
                        1,
                        $childSort,
                        $baseCurrencyCode,
                    );
                    if ($childCreated) {
                        $createdCount++;
                    }
                }
            }

            return $createdCount;
        });
    }

    /**
     * @return array{0: Category, 1: bool}
     */
    private function firstOrCreateCategory(
        User $user,
        CategoryDomainType $domain,
        string $name,
        string $slug,
        string $iconKey,
        string $colorToken,
        ?int $parentId,
        int $depth,
        int $sortOrder,
        string $baseCurrencyCode,
    ): array {
        /** @var Category|null $existing */
        $existing = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('domain_type', $domain->value)
            ->where('slug', $slug)
            ->first();

        if ($existing !== null) {
            return [$existing, false];
        }

        $ledgerType = $domain->ledgerAccountType();
        $ledgerAccount = LedgerAccount::query()->withoutTenantScope()->create([
            'user_id' => $user->id,
            'code' => $domain->codePrefix().strtoupper(Str::random(10)),
            'name' => $name,
            'account_type' => $ledgerType,
            'normal_balance' => $ledgerType->normalBalance(),
            'currency_code' => $baseCurrencyCode,
            'system_key' => null,
            'is_system' => false,
            'is_active' => true,
        ]);

        $category = Category::query()->withoutTenantScope()->create([
            'user_id' => $user->id,
            'ledger_account_id' => $ledgerAccount->id,
            'parent_id' => $parentId,
            'domain_type' => $domain,
            'name' => $name,
            'slug' => $slug,
            'icon_key' => $iconKey,
            'color_token' => $colorToken,
            'description' => null,
            'depth' => $depth,
            'sort_order' => $sortOrder,
            'is_system' => true,
            'is_archived' => false,
            'archived_at' => null,
        ]);

        return [$category, true];
    }
}
