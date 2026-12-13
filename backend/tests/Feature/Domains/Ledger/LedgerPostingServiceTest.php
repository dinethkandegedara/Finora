<?php

declare(strict_types=1);

use App\Domains\Identity\Services\UserProvisioningService;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Exceptions\UnbalancedJournalException;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Ledger\Services\LedgerPostingService;
use App\Shared\Exceptions\FinoraDomainException;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('posts balanced single-currency, multi-line split, and cross-currency journal entries atomically', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Poster',
        'email' => 'poster@example.com',
        'password' => 'StrongPass#2026!',
        'base_currency_code' => 'LKR',
    ]);

    $bankLkr = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $user->id,
        'code' => 'BANK-LKR',
        'name' => 'Commercial Bank LKR',
        'account_type' => LedgerAccountType::ASSET,
        'normal_balance' => NormalBalance::DEBIT,
        'currency_code' => 'LKR',
    ]);
    $foodExp = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $user->id,
        'code' => 'EXP-FOOD',
        'name' => 'Food Expense',
        'account_type' => LedgerAccountType::EXPENSE,
        'normal_balance' => NormalBalance::DEBIT,
        'currency_code' => 'LKR',
    ]);
    $fuelExp = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $user->id,
        'code' => 'EXP-FUEL',
        'name' => 'Fuel Expense',
        'account_type' => LedgerAccountType::EXPENSE,
        'normal_balance' => NormalBalance::DEBIT,
        'currency_code' => 'LKR',
    ]);

    $service = app(LedgerPostingService::class);

    // Multi-line split post
    $entry = $service->post($user, new JournalPostingDraft(
        entryDate: '2026-12-14',
        description: 'Supermarket + Fuel split',
        sourceType: 'transaction',
        sourceId: 101,
        lines: [
            new JournalLineDraft($foodExp->id, NormalBalance::DEBIT, '3500.00', 'LKR'),
            new JournalLineDraft($fuelExp->id, NormalBalance::DEBIT, '1500.00', 'LKR'),
            new JournalLineDraft($bankLkr->id, NormalBalance::CREDIT, '5000.00', 'LKR'),
        ],
    ));

    expect($entry->entry_number)->toBe('JE-202612-000001')
        ->and($entry->lines)->toHaveCount(3);

    // Cross-currency USD entry with FX snapshot (100 USD @ 300 LKR = 30,000 LKR)
    ExchangeRate::query()->create([
        'user_id' => null,
        'from_currency_code' => 'USD',
        'to_currency_code' => 'LKR',
        'rate' => '300.0000000000',
        'rate_date' => '2026-12-14',
        'source' => 'system_feed',
    ]);

    $fxEntry = $service->post($user, new JournalPostingDraft(
        entryDate: '2026-12-14',
        description: 'USD software subscription',
        sourceType: 'transaction',
        sourceId: 102,
        lines: [
            new JournalLineDraft($foodExp->id, NormalBalance::DEBIT, '100.00', 'USD'),
            new JournalLineDraft($bankLkr->id, NormalBalance::CREDIT, '30000.00', 'LKR'),
        ],
    ));

    expect($fxEntry->entry_number)->toBe('JE-202612-000002')
        ->and($fxEntry->lines[0]->debit_base_amount)->toBe('30000.0000')
        ->and($fxEntry->lines[1]->credit_base_amount)->toBe('30000.0000');
});

it('rejects unbalanced entries (even 0.0001 off), single-line drafts, inactive accounts, and cross-tenant accounts', function (): void {
    $provisioning = app(UserProvisioningService::class);
    $userA = $provisioning->provision(['name' => 'A', 'email' => 'lp-a@example.com', 'password' => 'StrongPass#2026!', 'base_currency_code' => 'USD']);
    $userB = $provisioning->provision(['name' => 'B', 'email' => 'lp-b@example.com', 'password' => 'StrongPass#2026!', 'base_currency_code' => 'USD']);

    $accA1 = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $userA->id, 'code' => 'A1', 'name' => 'Cash', 'account_type' => LedgerAccountType::ASSET, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'USD',
    ]);
    $accA2 = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $userA->id, 'code' => 'A2', 'name' => 'Exp', 'account_type' => LedgerAccountType::EXPENSE, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'USD',
    ]);
    $inactiveAcc = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $userA->id, 'code' => 'A3', 'name' => 'Old', 'account_type' => LedgerAccountType::ASSET, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'USD', 'is_active' => false,
    ]);
    $accB = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $userB->id, 'code' => 'B1', 'name' => 'B Cash', 'account_type' => LedgerAccountType::ASSET, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'USD',
    ]);

    $service = app(LedgerPostingService::class);

    // Off by 0.0001
    expect(fn () => $service->post($userA, new JournalPostingDraft('2026-12-14', 'Bad', 'manual', null, [
        new JournalLineDraft($accA2->id, NormalBalance::DEBIT, '10.0001', 'USD'),
        new JournalLineDraft($accA1->id, NormalBalance::CREDIT, '10.0000', 'USD'),
    ])))->toThrow(UnbalancedJournalException::class);

    // Single line
    expect(fn () => $service->post($userA, new JournalPostingDraft('2026-12-14', 'One', 'manual', null, [
        new JournalLineDraft($accA1->id, NormalBalance::DEBIT, '10.00', 'USD'),
    ])))->toThrow(FinoraDomainException::class);

    // Inactive account
    expect(fn () => $service->post($userA, new JournalPostingDraft('2026-12-14', 'Inactive', 'manual', null, [
        new JournalLineDraft($inactiveAcc->id, NormalBalance::DEBIT, '10.00', 'USD'),
        new JournalLineDraft($accA1->id, NormalBalance::CREDIT, '10.00', 'USD'),
    ])))->toThrow(FinoraDomainException::class);

    // Cross-tenant account injection
    expect(fn () => $service->post($userA, new JournalPostingDraft('2026-12-14', 'Steal', 'manual', null, [
        new JournalLineDraft($accA1->id, NormalBalance::DEBIT, '10.00', 'USD'),
        new JournalLineDraft($accB->id, NormalBalance::CREDIT, '10.00', 'USD'),
    ])))->toThrow(AuthorizationException::class);

    expect(JournalEntry::query()->withoutTenantScope()->count())->toBe(0);
});
