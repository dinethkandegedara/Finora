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
        Schema::create('journal_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('entry_number', 40);
            $table->date('entry_date');
            $table->string('description', 255);
            $table->string('source_type', 64);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->enum('status', ['posted', 'reversed'])->default('posted');
            $table->foreignId('reversal_of_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('reversed_by_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->timestamp('posted_at');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'entry_number'], 'uq_journal_entries_user_number');
            $table->index(['user_id', 'entry_date', 'id'], 'idx_journal_entries_user_date');
            $table->index(['user_id', 'source_type', 'source_id'], 'idx_journal_entries_source');
        });

        Schema::create('journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->unsignedSmallInteger('line_order')->default(1);
            $table->char('currency_code', 3);
            $table->decimal('debit_native_amount', 19, 4)->default(0);
            $table->decimal('credit_native_amount', 19, 4)->default(0);
            $table->decimal('fx_rate_to_base', 24, 10)->default(1);
            $table->decimal('debit_base_amount', 19, 4)->default(0);
            $table->decimal('credit_base_amount', 19, 4)->default(0);
            $table->string('memo', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('currency_code')
                ->references('code')
                ->on('currencies')
                ->restrictOnDelete();

            $table->index(['user_id', 'ledger_account_id', 'journal_entry_id'], 'idx_journal_lines_account');
            $table->index(['user_id', 'journal_entry_id'], 'idx_journal_lines_entry');
        });

        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT chk_jl_non_negative_native CHECK (debit_native_amount >= 0 AND credit_native_amount >= 0)');
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT chk_jl_non_negative_base CHECK (debit_base_amount >= 0 AND credit_base_amount >= 0)');
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT chk_jl_exclusive_side CHECK ((debit_native_amount > 0 AND credit_native_amount = 0) OR (credit_native_amount > 0 AND debit_native_amount = 0))');
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT chk_jl_positive_fx CHECK (fx_rate_to_base > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
    }
};
