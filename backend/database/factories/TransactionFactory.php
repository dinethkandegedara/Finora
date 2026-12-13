<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Ledger\Services\LedgerPostingService;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Creates a transaction backed by a real balanced journal entry (Bank CR / Expense DR, 25.0000 USD).
 *
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    protected $model = Transaction::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'financial_account_id' => function (array $attrs): int {
                return FinancialAccount::factory()->create(['user_id' => $attrs['user_id']])->id;
            },
            'journal_entry_id' => function (array $attrs): int {
                /** @var User $user */
                $user = User::query()->findOrFail($attrs['user_id']);
                $user->financialProfile()->firstOrCreate([], ['base_currency_code' => 'USD']);

                $account = FinancialAccount::query()->withoutTenantScope()->findOrFail($attrs['financial_account_id']);

                $expenseLedger = LedgerAccount::query()->withoutTenantScope()->create([
                    'user_id' => $user->id,
                    'code' => 'TX-EX-'.strtoupper(Str::random(8)),
                    'name' => 'Factory Expense',
                    'account_type' => LedgerAccountType::EXPENSE,
                    'normal_balance' => NormalBalance::DEBIT,
                    'currency_code' => 'USD',
                    'system_key' => null,
                    'is_system' => false,
                    'is_active' => true,
                ]);

                $entry = app(LedgerPostingService::class)->post($user, new JournalPostingDraft(
                    entryDate: now()->toDateString(),
                    description: 'Factory transaction',
                    sourceType: 'transaction_factory',
                    sourceId: null,
                    lines: [
                        new JournalLineDraft($expenseLedger->id, NormalBalance::DEBIT, '25.0000', 'USD'),
                        new JournalLineDraft($account->ledger_account_id, NormalBalance::CREDIT, '25.0000', 'USD'),
                    ],
                ));

                return $entry->id;
            },
            'counter_account_id' => null,
            'category_id' => null,
            'parent_transaction_id' => null,
            'transaction_type' => TransactionType::EXPENSE,
            'status' => TransactionStatus::POSTED,
            'transaction_date' => now()->toDateString(),
            'currency_code' => 'USD',
            'amount' => '25.0000',
            'base_currency_code' => 'USD',
            'fx_rate_to_base' => '1.0000000000',
            'base_amount' => '25.0000',
            'payee' => fake()->company(),
            'description' => fake()->sentence(3),
            'notes' => null,
            'reference_number' => null,
            'is_split' => false,
            'is_reconciled' => false,
            'duplicate_fingerprint' => null,
            'import_batch_id' => null,
            'voided_at' => null,
            'void_reason' => null,
        ];
    }
}
