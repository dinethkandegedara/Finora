<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('financial_account_id')->constrained('financial_accounts')->restrictOnDelete();
            $table->date('statement_date');
            $table->decimal('statement_balance', 19, 4);
            $table->decimal('starting_cleared_balance', 19, 4)->default('0.0000');
            $table->decimal('cleared_balance', 19, 4)->default('0.0000');
            $table->decimal('discrepancy', 19, 4)->default('0.0000');
            $table->string('status', 20)->default('in_progress');
            $table->foreignId('adjustment_journal_entry_id')
                ->nullable()
                ->constrained('journal_entries')
                ->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'financial_account_id', 'status'], 'idx_reconciliations_user_account_status');
            $table->index(['financial_account_id', 'statement_date'], 'idx_reconciliations_account_date');
        });

        Schema::create('account_reconciliation_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reconciliation_id')->constrained('account_reconciliations')->cascadeOnDelete();
            $table->foreignId('journal_line_id')->constrained('journal_lines')->restrictOnDelete();
            $table->boolean('is_cleared')->default(true);
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();

            $table->unique(['reconciliation_id', 'journal_line_id'], 'uq_recon_items_recon_line');
            $table->index(['user_id', 'journal_line_id'], 'idx_recon_items_user_line');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_reconciliation_items');
        Schema::dropIfExists('account_reconciliations');
    }
};
