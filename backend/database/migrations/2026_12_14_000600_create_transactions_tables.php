<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('financial_account_id')->constrained('financial_accounts')->restrictOnDelete();
            $table->foreignId('counter_account_id')->nullable()->constrained('financial_accounts')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->foreignId('parent_transaction_id')->nullable()->constrained('transactions')->restrictOnDelete();
            $table->enum('transaction_type', [
                'income',
                'expense',
                'transfer',
                'refund',
                'adjustment',
                'debt_receipt',
                'debt_repayment',
                'asset_purchase',
                'asset_disposal',
                'investment_buy',
                'investment_sell',
                'investment_income',
            ]);
            $table->enum('status', ['posted', 'voided'])->default('posted');
            $table->date('transaction_date');
            $table->char('currency_code', 3);
            $table->decimal('amount', 19, 4);
            $table->char('base_currency_code', 3);
            $table->decimal('fx_rate_to_base', 24, 10)->default('1.0000000000');
            $table->decimal('base_amount', 19, 4);
            $table->string('payee', 160)->nullable();
            $table->string('description', 255);
            $table->text('notes')->nullable();
            $table->string('reference_number', 80)->nullable();
            $table->boolean('is_split')->default(false);
            $table->boolean('is_reconciled')->default(false);
            $table->char('duplicate_fingerprint', 64)->nullable();
            $table->unsignedBigInteger('import_batch_id')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->foreign('base_currency_code')->references('code')->on('currencies')->restrictOnDelete();

            $table->index(['user_id', 'transaction_date', 'id'], 'idx_txn_user_date_id');
            $table->index(['user_id', 'financial_account_id', 'transaction_date'], 'idx_txn_user_account_date');
            $table->index(['user_id', 'category_id', 'transaction_date'], 'idx_txn_user_category_date');
            $table->index(['user_id', 'duplicate_fingerprint'], 'idx_txn_user_fingerprint');
            $table->index(['user_id', 'import_batch_id'], 'idx_txn_user_import_batch');
        });

        Schema::create('transaction_splits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->decimal('amount', 19, 4);
            $table->decimal('base_amount', 19, 4);
            $table->string('memo', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'category_id'], 'idx_txn_splits_user_category');
            $table->index(['transaction_id', 'sort_order'], 'idx_txn_splits_txn_order');
        });

        Schema::create('transaction_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('transaction_id')->constrained('transactions')->restrictOnDelete();
            $table->unsignedInteger('revision_number');
            $table->enum('action', ['created', 'updated', 'voided']);
            $table->unsignedBigInteger('previous_journal_entry_id')->nullable();
            $table->unsignedBigInteger('new_journal_entry_id')->nullable();
            $table->json('snapshot_before')->nullable();
            $table->json('snapshot_after');
            $table->string('change_reason', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['transaction_id', 'revision_number'], 'uq_txn_revisions_txn_rev');
            $table->index(['user_id', 'transaction_id'], 'idx_txn_revisions_user_txn');
        });

        DB::statement('ALTER TABLE transactions ADD CONSTRAINT chk_txn_amount_positive CHECK (amount > 0)');
        DB::statement('ALTER TABLE transaction_splits ADD CONSTRAINT chk_txn_split_amount_positive CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_revisions');
        Schema::dropIfExists('transaction_splits');
        Schema::dropIfExists('transactions');
    }
};
