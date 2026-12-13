<?php

declare(strict_types=1);

use App\Domains\Identity\Services\UserProvisioningService;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Ledger\Services\LedgerPostingService;
use App\Domains\Ledger\Services\LedgerReversalService;
use App\Shared\Money\MoneyMathService;
use App\Shared\Money\MoneyValue;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('maintains 0.0000 drift across 50 interleaved multi-currency entries, splits, FX shifts, backdated posts, reversals and replacements', function (): void {
    $prov = app(UserProvisioningService::class);
    $posting = app(LedgerPostingService::class);
    $reversals = app(LedgerReversalService::class);
    $math = app(MoneyMathService::class);

    $userA = $prov->provision(['name' => 'Stress A', 'email' => 'stress-a@example.com', 'password' => 'StrongPass#2026!', 'base_currency_code' => 'LKR']);
    $userB = $prov->provision(['name' => 'Stress B', 'email' => 'stress-b@example.com', 'password' => 'StrongPass#2026!', 'base_currency_code' => 'USD']);

    $bankA = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $userA->id, 'code' => 'A-BANK', 'name' => 'Bank LKR', 'account_type' => LedgerAccountType::ASSET, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'LKR',
    ]);
    $expA = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $userA->id, 'code' => 'A-EXP', 'name' => 'General Exp', 'account_type' => LedgerAccountType::EXPENSE, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'LKR',
    ]);
    $incA = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $userA->id, 'code' => 'A-INC', 'name' => 'Income', 'account_type' => LedgerAccountType::INCOME, 'normal_balance' => NormalBalance::CREDIT, 'currency_code' => 'LKR',
    ]);

    $bankB = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $userB->id, 'code' => 'B-BANK', 'name' => 'Bank USD', 'account_type' => LedgerAccountType::ASSET, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'USD',
    ]);
    $expB = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $userB->id, 'code' => 'B-EXP', 'name' => 'Exp USD', 'account_type' => LedgerAccountType::EXPENSE, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'USD',
    ]);

    // Seed Day 1 FX rates (USD, JPY 0-dec, KWD 3-dec -> LKR)
    ExchangeRate::query()->create(['user_id' => null, 'from_currency_code' => 'USD', 'to_currency_code' => 'LKR', 'rate' => '300.0000000000', 'rate_date' => '2026-11-01', 'source' => 'system_feed']);
    ExchangeRate::query()->create(['user_id' => null, 'from_currency_code' => 'JPY', 'to_currency_code' => 'LKR', 'rate' => '2.0000000000', 'rate_date' => '2026-11-01', 'source' => 'system_feed']);
    ExchangeRate::query()->create(['user_id' => null, 'from_currency_code' => 'KWD', 'to_currency_code' => 'LKR', 'rate' => '980.0000000000', 'rate_date' => '2026-11-01', 'source' => 'system_feed']);

    // Day 1 USD entry for User A
    $day1UsdEntry = $posting->post($userA, new JournalPostingDraft('2026-11-01', 'Day 1 USD bill', 'transaction', 1, [
        new JournalLineDraft($expA->id, NormalBalance::DEBIT, '20.00', 'USD'),
        new JournalLineDraft($bankA->id, NormalBalance::CREDIT, '6000.00', 'LKR'),
    ]));
    $day1OriginalBase = $day1UsdEntry->lines[0]->debit_base_amount;
    expect($day1OriginalBase)->toBe('6000.0000');

    // Largest-Remainder splits of 100.00 across 3, 7, and 11 lines -> zero penny loss
    foreach ([3, 7, 11] as $parts) {
        $chunks = $math->allocateEqual(new MoneyValue('100.00', 'LKR', 2), $parts);
        $lines = [new JournalLineDraft($bankA->id, NormalBalance::CREDIT, '100.00', 'LKR')];
        foreach ($chunks as $chunk) {
            $lines[] = new JournalLineDraft($expA->id, NormalBalance::DEBIT, $chunk->amount, 'LKR');
        }
        $posting->post($userA, new JournalPostingDraft('2026-11-05', "Split {$parts} ways", 'transaction', null, $lines));
    }

    // Interleaved multi-currency + multi-user entries (40 entries)
    $postedEntriesA = [];
    for ($i = 1; $i <= 20; $i++) {
        $date = $i <= 10 ? sprintf('2026-11-%02d', $i + 5) : sprintf('2026-12-%02d', $i - 9);
        $postedEntriesA[] = $posting->post($userA, new JournalPostingDraft($date, "Income #{$i}", 'transaction', $i, [
            new JournalLineDraft($bankA->id, NormalBalance::DEBIT, (string) ($i * 1000).'.00', 'LKR'),
            new JournalLineDraft($incA->id, NormalBalance::CREDIT, (string) ($i * 1000).'.00', 'LKR'),
        ]));

        // Interleaved User B posting
        $posting->post($userB, new JournalPostingDraft($date, "User B Exp #{$i}", 'transaction', $i, [
            new JournalLineDraft($expB->id, NormalBalance::DEBIT, '25.50', 'USD'),
            new JournalLineDraft($bankB->id, NormalBalance::CREDIT, '25.50', 'USD'),
        ]));
    }

    // JPY (0-decimal) and KWD (3-decimal) foreign entries
    $posting->post($userA, new JournalPostingDraft('2026-11-20', 'JPY purchase', 'transaction', 90, [
        new JournalLineDraft($expA->id, NormalBalance::DEBIT, '1500', 'JPY'),
        new JournalLineDraft($bankA->id, NormalBalance::CREDIT, '3000.00', 'LKR'),
    ]));
    $posting->post($userA, new JournalPostingDraft('2026-11-21', 'KWD purchase', 'transaction', 91, [
        new JournalLineDraft($expA->id, NormalBalance::DEBIT, '10.000', 'KWD'),
        new JournalLineDraft($bankA->id, NormalBalance::CREDIT, '9800.00', 'LKR'),
    ]));

    // Day 30 FX rate shift — MUST NOT alter Day 1 base_amount
    ExchangeRate::query()->create(['user_id' => null, 'from_currency_code' => 'USD', 'to_currency_code' => 'LKR', 'rate' => '340.0000000000', 'rate_date' => '2026-12-01', 'source' => 'system_feed']);
    expect($day1UsdEntry->fresh(['lines'])?->lines[0]->debit_base_amount)->toBe('6000.0000');

    // Backdated Oct entry (tests snapshot rollup recalculation across Oct -> Nov -> Dec)
    $posting->post($userA, new JournalPostingDraft('2026-10-15', 'Backdated Oct bonus', 'transaction', 99, [
        new JournalLineDraft($bankA->id, NormalBalance::DEBIT, '50000.00', 'LKR'),
        new JournalLineDraft($incA->id, NormalBalance::CREDIT, '50000.00', 'LKR'),
    ]));

    // Reversal + Reverse-and-Replace
    $reversals->reverse($userA, $postedEntriesA[0], 'Voided duplicate');
    $reversals->reverseAndReplace(
        $userA,
        $postedEntriesA[1],
        new JournalPostingDraft('2026-11-07', 'Corrected Income #2', 'transaction', 2, [
            new JournalLineDraft($bankA->id, NormalBalance::DEBIT, '2500.00', 'LKR'),
            new JournalLineDraft($incA->id, NormalBalance::CREDIT, '2500.00', 'LKR'),
        ]),
        'Amount correction',
    );

    expect(JournalEntry::query()->withoutTenantScope()->count())->toBeGreaterThanOrEqual(50);

    // Assert 0.0000 drift across ALL invariants for BOTH isolated users
    LedgerInvariantAssertions::assertLedgerBalanced($userA);
    LedgerInvariantAssertions::assertTrialBalanceZeroDrift($userA);
    LedgerInvariantAssertions::assertSnapshotsMatchLiveLedger($userA);

    LedgerInvariantAssertions::assertLedgerBalanced($userB);
    LedgerInvariantAssertions::assertTrialBalanceZeroDrift($userB);
    LedgerInvariantAssertions::assertSnapshotsMatchLiveLedger($userB);
});
