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
        Schema::create('liabilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('ledger_account_id')->unique()->constrained('ledger_accounts')->restrictOnDelete();
            $table->string('name', 140);
            $table->enum('liability_type', [
                'personal_loan', 'vehicle_lease', 'gold_pawn', 'credit_card',
                'borrowed_money', 'mortgage', 'business_personal_liability', 'custom',
            ]);
            $table->string('lender_name', 140)->nullable();
            $table->string('account_reference', 80)->nullable();
            $table->char('currency_code', 3);
            $table->decimal('principal_original', 19, 4);
            $table->decimal('principal_outstanding', 19, 4);
            $table->decimal('accrued_interest_unpaid', 19, 4)->default('0.0000');
            $table->decimal('unpaid_fees', 19, 4)->default('0.0000');
            $table->enum('interest_convention', [
                'simple', 'compound', 'fixed_fee', 'reducing_balance', 'flat_rate',
                'daily_accrual', 'monthly_accrual', 'annual_accrual', 'custom_tiered',
            ]);
            $table->enum('day_count_basis', ['act_365', 'act_360', '30_360', 'whole_months'])->default('act_365');
            $table->enum('compounding_frequency', ['none', 'daily', 'monthly', 'quarterly', 'annual'])->default('monthly');
            $table->decimal('interest_rate', 10, 6)->default('0.000000');
            $table->enum('rate_period', ['annual', 'monthly', 'daily', 'flat_term'])->default('annual');
            $table->enum('payment_frequency', ['weekly', 'biweekly', 'monthly', 'quarterly', 'maturity_bullet', 'irregular'])
                ->default('monthly');
            $table->unsignedInteger('term_periods')->nullable();
            $table->date('start_date');
            $table->date('first_payment_date')->nullable();
            $table->date('maturity_date')->nullable();
            $table->date('last_accrual_date');
            $table->enum('prepayment_mode', ['reduce_term', 'recast_installment'])->default('reduce_term');
            $table->json('payment_waterfall_json')->nullable();
            $table->json('custom_rule_config')->nullable();
            $table->unsignedBigInteger('linked_asset_id')->nullable(); // FK wired in Phase 14
            $table->enum('status', ['active', 'paid_off', 'defaulted', 'settled_early', 'forfeited', 'closed'])
                ->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['user_id', 'status', 'liability_type'], 'liabilities_user_status_type_idx');
        });

        Schema::create('liability_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('liability_id')->constrained('liabilities')->cascadeOnDelete();
            $table->unsignedInteger('installment_number');
            $table->date('due_date');
            $table->decimal('opening_principal', 19, 4);
            $table->decimal('scheduled_principal', 19, 4);
            $table->decimal('scheduled_interest', 19, 4);
            $table->decimal('scheduled_fees', 19, 4)->default('0.0000');
            $table->decimal('scheduled_total', 19, 4);
            $table->decimal('closing_principal', 19, 4);
            $table->decimal('paid_amount', 19, 4)->default('0.0000');
            $table->enum('status', ['upcoming', 'due', 'partial', 'paid', 'overdue', 'waived'])->default('upcoming');
            $table->timestamps();

            $table->index(['user_id', 'liability_id', 'installment_number'], 'liab_sched_user_liab_inst_idx');
            $table->index(['user_id', 'status', 'due_date'], 'liab_sched_user_status_due_idx');
        });

        Schema::create('liability_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('liability_id')->constrained('liabilities')->restrictOnDelete();
            $table->foreignId('transaction_id')->unique()->constrained('transactions')->restrictOnDelete();
            $table->foreignId('liability_schedule_id')->nullable()->constrained('liability_schedules')->nullOnDelete();
            $table->date('payment_date');
            $table->enum('payment_type', [
                'regular', 'partial', 'advance_principal', 'interest_only', 'late_fee', 'early_settlement',
            ]);
            $table->decimal('total_paid', 19, 4);
            $table->decimal('principal_component', 19, 4)->default('0.0000');
            $table->decimal('interest_component', 19, 4)->default('0.0000');
            $table->decimal('fee_component', 19, 4)->default('0.0000');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'liability_id', 'payment_date'], 'liab_pay_user_liab_date_idx');
        });

        Schema::create('debt_receivables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('counterparty_name', 140);
            $table->string('counterparty_contact', 160)->nullable();
            $table->char('currency_code', 3);
            $table->decimal('principal_lent', 19, 4);
            $table->decimal('principal_outstanding', 19, 4);
            $table->decimal('interest_rate', 10, 6)->default('0.000000');
            $table->enum('interest_convention', ['none', 'simple', 'monthly_accrual'])->default('none');
            $table->date('lent_date');
            $table->date('due_date')->nullable();
            $table->enum('status', ['active', 'partial', 'repaid', 'written_off'])->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['user_id', 'status', 'due_date'], 'debt_recv_user_status_due_idx');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE liabilities ADD CONSTRAINT chk_liabilities_principal_original_pos CHECK (principal_original > 0)');
            DB::statement('ALTER TABLE liabilities ADD CONSTRAINT chk_liabilities_principal_outstanding_nonneg CHECK (principal_outstanding >= 0)');
            DB::statement('ALTER TABLE liabilities ADD CONSTRAINT chk_liabilities_interest_rate_nonneg CHECK (interest_rate >= 0)');
            DB::statement('ALTER TABLE liability_payments ADD CONSTRAINT chk_liability_payments_components_sum CHECK (principal_component + interest_component + fee_component = total_paid)');
            DB::statement('ALTER TABLE debt_receivables ADD CONSTRAINT chk_debt_receivables_principal_lent_pos CHECK (principal_lent > 0)');
            DB::statement('ALTER TABLE debt_receivables ADD CONSTRAINT chk_debt_receivables_outstanding_nonneg CHECK (principal_outstanding >= 0)');
            DB::statement('ALTER TABLE debt_receivables ADD CONSTRAINT chk_debt_receivables_rate_nonneg CHECK (interest_rate >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('debt_receivables');
        Schema::dropIfExists('liability_payments');
        Schema::dropIfExists('liability_schedules');
        Schema::dropIfExists('liabilities');
    }
};
