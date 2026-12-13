<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_balance_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->char('period_month', 7);
            $table->decimal('debit_native_total', 19, 4)->default(0);
            $table->decimal('credit_native_total', 19, 4)->default(0);
            $table->decimal('debit_base_total', 19, 4)->default(0);
            $table->decimal('credit_base_total', 19, 4)->default(0);
            $table->decimal('closing_native_balance', 19, 4)->default(0);
            $table->decimal('closing_base_balance', 19, 4)->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'ledger_account_id', 'period_month'], 'uq_ledger_snapshots_user_acct_month');
            $table->index(['user_id', 'period_month'], 'idx_ledger_snapshots_user_month');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_balance_snapshots');
    }
};
