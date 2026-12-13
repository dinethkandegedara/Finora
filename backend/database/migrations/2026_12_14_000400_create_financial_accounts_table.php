<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('ledger_account_id')->unique()->constrained('ledger_accounts')->restrictOnDelete();
            $table->string('name', 120);
            $table->enum('account_type', [
                'cash',
                'bank',
                'savings',
                'current',
                'fixed_deposit',
                'digital_wallet',
                'credit_card',
                'investment',
                'foreign_currency',
            ]);
            $table->char('currency_code', 3);
            $table->string('institution_name', 120)->nullable();
            $table->string('account_number_masked', 32)->nullable();
            $table->decimal('opening_balance', 19, 4)->default(0);
            $table->date('opening_balance_date');
            $table->decimal('current_balance', 19, 4)->default(0);
            $table->boolean('include_in_net_worth')->default(true);
            $table->boolean('include_in_budget_pool')->default(true);
            $table->boolean('is_liquid')->default(true);
            $table->json('metadata')->nullable();
            $table->string('color_token', 32)->nullable();
            $table->string('icon_key', 64)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_archived')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->foreign('currency_code')
                ->references('code')
                ->on('currencies')
                ->restrictOnDelete();

            $table->index(['user_id', 'is_archived', 'sort_order'], 'idx_fin_accounts_user_archived');
            $table->index(['user_id', 'account_type', 'currency_code'], 'idx_fin_accounts_user_type_curr');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_accounts');
    }
};
