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
        Schema::create('merchants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 140);
            $table->string('normalized_name', 140);
            $table->foreignId('default_category_id')
                ->nullable()
                ->constrained('categories')
                ->nullOnDelete();
            $table->string('website_url', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'normalized_name'], 'merchants_user_normalized_unique');
        });

        Schema::create('expense_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('transaction_id')->unique()->constrained('transactions')->cascadeOnDelete();
            $table->foreignId('merchant_id')->nullable()->constrained('merchants')->nullOnDelete();
            $table->enum('expense_nature', ['fixed', 'variable', 'discretionary'])->default('variable');
            $table->boolean('is_essential')->default(true);
            $table->boolean('is_business_activity')->default(false);
            $table->boolean('is_tax_relevant')->default(false);
            $table->boolean('is_reimbursable')->default(false);
            $table->decimal('personal_share_amount', 19, 4);
            $table->decimal('reimbursable_share_amount', 19, 4)->default('0.0000');
            $table->timestamps();

            $table->index(['user_id', 'expense_nature', 'is_essential'], 'expense_details_user_nature_essential_idx');
            $table->index(['user_id', 'merchant_id'], 'expense_details_user_merchant_idx');
        });

        Schema::create('spending_limits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->enum('scope_type', ['category', 'merchant', 'total_discretionary']);
            $table->foreignId('category_id')->nullable()->constrained('categories')->cascadeOnDelete();
            $table->foreignId('merchant_id')->nullable()->constrained('merchants')->cascadeOnDelete();
            $table->enum('period_type', ['daily', 'weekly', 'monthly'])->default('monthly');
            $table->decimal('limit_amount', 19, 4);
            $table->char('currency_code', 3);
            $table->unsignedTinyInteger('warning_threshold_percent')->default(80);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['user_id', 'is_active', 'scope_type'], 'spending_limits_user_active_scope_idx');
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->foreignId('merchant_id')->nullable()->constrained('merchants')->nullOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('financial_account_id')->nullable()->constrained('financial_accounts')->nullOnDelete();
            $table->enum('billing_cycle', ['weekly', 'biweekly', 'monthly', 'quarterly', 'semi_annual', 'annual'])
                ->default('monthly');
            $table->decimal('amount', 19, 4);
            $table->decimal('previous_amount', 19, 4)->nullable();
            $table->char('currency_code', 3);
            $table->date('start_date');
            $table->date('next_billing_date');
            $table->date('trial_ends_at')->nullable();
            $table->unsignedTinyInteger('cancel_reminder_days')->default(3);
            $table->enum('status', ['active', 'paused', 'cancelled'])->default('active');
            $table->boolean('auto_renew')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['user_id', 'status', 'next_billing_date'], 'subscriptions_user_status_next_idx');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE spending_limits ADD CONSTRAINT chk_spending_limits_amount_positive CHECK (limit_amount > 0)');
            DB::statement('ALTER TABLE spending_limits ADD CONSTRAINT chk_spending_limits_threshold_range CHECK (warning_threshold_percent BETWEEN 1 AND 100)');
            DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT chk_subscriptions_amount_positive CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('spending_limits');
        Schema::dropIfExists('expense_details');
        Schema::dropIfExists('merchants');
    }
};
