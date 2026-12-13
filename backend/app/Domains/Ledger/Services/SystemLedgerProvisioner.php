<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Models\LedgerAccount;

class SystemLedgerProvisioner
{
    public function provisionForUser(User $user): void
    {
        $baseCurrency = $user->financialProfile()->value('base_currency_code');
        $currencyCode = is_string($baseCurrency) && strlen($baseCurrency) === 3 ? $baseCurrency : 'USD';

        foreach (SystemLedgerKey::cases() as $key) {
            $type = $key->accountType();

            LedgerAccount::query()->withoutTenantScope()->firstOrCreate(
                [
                    'user_id' => $user->id,
                    'system_key' => $key->value,
                ],
                [
                    'code' => $key->code(),
                    'name' => $key->label(),
                    'account_type' => $type,
                    'normal_balance' => $type->normalBalance(),
                    'currency_code' => $currencyCode,
                    'is_system' => true,
                    'is_active' => true,
                ],
            );
        }
    }

    public function getSystemAccount(User $user, SystemLedgerKey $key): LedgerAccount
    {
        /** @var LedgerAccount|null $account */
        $account = LedgerAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('system_key', $key->value)
            ->first();

        if ($account !== null) {
            return $account;
        }

        $this->provisionForUser($user);

        /** @var LedgerAccount $provisioned */
        $provisioned = LedgerAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('system_key', $key->value)
            ->firstOrFail();

        return $provisioned;
    }
}
