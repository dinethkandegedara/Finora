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
        Schema::create('income_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->enum('income_type', [
                'salary',
                'freelance',
                'business',
                'gig_work',
                'commission',
                'rental',
                'investment',
                'gift',
                'other',
            ]);
            $table->enum('stability_type', ['fixed', 'variable', 'mixed'])->default('fixed');
            $table->enum('pay_cadence', [
                'weekly',
                'biweekly',
                'semi_monthly',
                'monthly',
                'quarterly',
                'annual',
                'irregular',
            ])->default('monthly');
            $table->string('payer_name', 140)->nullable();
            $table->char('default_currency_code', 3);
            $table->foreignId('default_financial_account_id')
                ->nullable()
                ->constrained('financial_accounts')
                ->nullOnDelete();
            $table->foreignId('default_category_id')
                ->nullable()
                ->constrained('categories')
                ->nullOnDelete();
            $table->decimal('expected_gross_amount', 19, 4)->nullable();
            $table->decimal('expected_net_amount', 19, 4)->nullable();
            $table->unsignedTinyInteger('expected_pay_day')->nullable();
            $table->json('default_deductions_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('default_currency_code')
                ->references('code')
                ->on('currencies')
                ->restrictOnDelete();

            $table->index(['user_id', 'is_active', 'income_type'], 'income_sources_user_active_type_idx');
        });

        Schema::create('income_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('income_source_id')->constrained('income_sources')->restrictOnDelete();
            $table->foreignId('transaction_id')->unique()->constrained('transactions')->restrictOnDelete();
            $table->date('received_date');
            $table->date('pay_period_start')->nullable();
            $table->date('pay_period_end')->nullable();
            $table->char('currency_code', 3);
            $table->decimal('gross_amount', 19, 4);
            $table->decimal('total_deductions_amount', 19, 4)->default('0.0000');
            $table->decimal('net_amount', 19, 4);
            $table->decimal('base_gross_amount', 19, 4);
            $table->decimal('base_net_amount', 19, 4);
            $table->string('reference_number', 80)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('currency_code')
                ->references('code')
                ->on('currencies')
                ->restrictOnDelete();

            $table->index(['user_id', 'received_date'], 'income_records_user_date_idx');
            $table->index(['user_id', 'income_source_id', 'received_date'], 'income_records_user_source_date_idx');
        });

        Schema::create('income_deductions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('income_record_id')->constrained('income_records')->cascadeOnDelete();
            $table->enum('deduction_type', [
                'tax',
                'pension_retirement',
                'insurance',
                'platform_commission',
                'union_fee',
                'loan_withholding',
                'other',
            ]);
            $table->string('label', 100);
            $table->decimal('amount', 19, 4);
            $table->decimal('base_amount', 19, 4);
            $table->foreignId('expense_category_id')
                ->nullable()
                ->constrained('categories')
                ->restrictOnDelete();
            $table->foreignId('destination_account_id')
                ->nullable()
                ->constrained('financial_accounts')
                ->restrictOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'deduction_type'], 'income_deductions_user_type_idx');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE income_records ADD CONSTRAINT chk_income_records_gross_positive CHECK (gross_amount > 0)');
            DB::statement('ALTER TABLE income_records ADD CONSTRAINT chk_income_records_deductions_nonneg CHECK (total_deductions_amount >= 0)');
            DB::statement('ALTER TABLE income_records ADD CONSTRAINT chk_income_records_net_nonneg CHECK (net_amount >= 0)');
            DB::statement('ALTER TABLE income_deductions ADD CONSTRAINT chk_income_deductions_amount_positive CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('income_deductions');
        Schema::dropIfExists('income_records');
        Schema::dropIfExists('income_sources');
    }
};
