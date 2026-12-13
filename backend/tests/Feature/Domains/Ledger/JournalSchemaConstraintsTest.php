<?php

declare(strict_types=1);

use App\Domains\Identity\Services\UserProvisioningService;
use App\Domains\Ledger\Enums\JournalEntryStatus;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Models\JournalLine;
use App\Domains\Ledger\Models\LedgerAccount;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('enforces MySQL CHECK constraints, ON DELETE RESTRICT, and Eloquent immutability on journal tables', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Schema Guard',
        'email' => 'guard@example.com',
        'password' => 'StrongPass#2026!',
        'base_currency_code' => 'USD',
    ]);

    $account = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $user->id,
        'code' => 'CASH-001',
        'name' => 'Cash Wallet',
        'account_type' => LedgerAccountType::ASSET,
        'normal_balance' => NormalBalance::DEBIT,
        'currency_code' => 'USD',
        'is_system' => false,
        'is_active' => true,
    ]);

    $entry = JournalEntry::query()->withoutTenantScope()->create([
        'user_id' => $user->id,
        'entry_number' => 'JE-202612-000001',
        'entry_date' => '2026-12-14',
        'description' => 'Constraint check entry',
        'source_type' => 'manual',
        'status' => JournalEntryStatus::POSTED,
        'posted_at' => now(),
        'created_at' => now(),
    ]);

    // 1. Negative amount rejected by CHECK constraint
    expect(fn () => JournalLine::query()->withoutTenantScope()->create([
        'user_id' => $user->id,
        'journal_entry_id' => $entry->id,
        'ledger_account_id' => $account->id,
        'line_order' => 1,
        'currency_code' => 'USD',
        'debit_native_amount' => '-10.0000',
        'credit_native_amount' => '0.0000',
        'fx_rate_to_base' => '1.0000000000',
        'debit_base_amount' => '-10.0000',
        'credit_base_amount' => '0.0000',
        'created_at' => now(),
    ]))->toThrow(QueryException::class);

    // 2. Dual debit + credit on same line rejected by CHECK constraint
    expect(fn () => JournalLine::query()->withoutTenantScope()->create([
        'user_id' => $user->id,
        'journal_entry_id' => $entry->id,
        'ledger_account_id' => $account->id,
        'line_order' => 1,
        'currency_code' => 'USD',
        'debit_native_amount' => '10.0000',
        'credit_native_amount' => '10.0000',
        'fx_rate_to_base' => '1.0000000000',
        'debit_base_amount' => '10.0000',
        'credit_base_amount' => '10.0000',
        'created_at' => now(),
    ]))->toThrow(QueryException::class);

    // 3. Zero-amount line rejected by CHECK constraint
    expect(fn () => JournalLine::query()->withoutTenantScope()->create([
        'user_id' => $user->id,
        'journal_entry_id' => $entry->id,
        'ledger_account_id' => $account->id,
        'line_order' => 1,
        'currency_code' => 'USD',
        'debit_native_amount' => '0.0000',
        'credit_native_amount' => '0.0000',
        'fx_rate_to_base' => '1.0000000000',
        'debit_base_amount' => '0.0000',
        'credit_base_amount' => '0.0000',
        'created_at' => now(),
    ]))->toThrow(QueryException::class);

    // 4. Valid line inserts cleanly, then refuses Eloquent update/delete & protects LedgerAccount via RESTRICT
    $line = JournalLine::query()->withoutTenantScope()->create([
        'user_id' => $user->id,
        'journal_entry_id' => $entry->id,
        'ledger_account_id' => $account->id,
        'line_order' => 1,
        'currency_code' => 'USD',
        'debit_native_amount' => '50.0000',
        'credit_native_amount' => '0.0000',
        'fx_rate_to_base' => '1.0000000000',
        'debit_base_amount' => '50.0000',
        'credit_base_amount' => '0.0000',
        'created_at' => now(),
    ]);

    expect(fn () => $line->update(['memo' => 'tamper']))->toThrow(LogicException::class)
        ->and(fn () => $line->delete())->toThrow(LogicException::class)
        ->and(fn () => $entry->update(['description' => 'tamper']))->toThrow(LogicException::class)
        ->and(fn () => DB::table('ledger_accounts')->where('id', $account->id)->delete())->toThrow(QueryException::class);
});
