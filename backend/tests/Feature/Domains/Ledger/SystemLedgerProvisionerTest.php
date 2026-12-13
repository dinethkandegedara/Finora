<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('automatically provisions all 10 system ledger accounts on registration and stays idempotent', function (): void {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Ledger User',
        'email' => 'ledger-prov@example.com',
        'password' => 'StrongPass#2026!',
        'password_confirmation' => 'StrongPass#2026!',
        'country_code' => 'LK',
    ])->assertCreated();

    /** @var User $user */
    $user = User::query()->where('email', 'ledger-prov@example.com')->firstOrFail();

    $accounts = LedgerAccount::query()->withoutTenantScope()->where('user_id', $user->id)->where('is_system', true)->get();
    expect($accounts)->toHaveCount(10);

    // Re-running provisioner creates zero duplicates
    $provisioner = app(SystemLedgerProvisioner::class);
    $provisioner->provisionForUser($user);
    expect(LedgerAccount::query()->withoutTenantScope()->where('user_id', $user->id)->where('is_system', true)->count())->toBe(10);

    // Verify normal balances and currency match FINANCIAL_RULES.md
    $openingEq = $provisioner->getSystemAccount($user, SystemLedgerKey::OPENING_BALANCE_EQUITY);
    $interestExp = $provisioner->getSystemAccount($user, SystemLedgerKey::LOAN_INTEREST_EXPENSE);
    $lentRec = $provisioner->getSystemAccount($user, SystemLedgerKey::MONEY_LENT_RECEIVABLE);

    expect($openingEq->normal_balance)->toBe(NormalBalance::CREDIT)
        ->and($openingEq->currency_code)->toBe('LKR')
        ->and($interestExp->normal_balance)->toBe(NormalBalance::DEBIT)
        ->and($lentRec->normal_balance)->toBe(NormalBalance::DEBIT);

    // System ledger account cannot be deleted
    expect(fn () => $openingEq->delete())->toThrow(LogicException::class);
});
