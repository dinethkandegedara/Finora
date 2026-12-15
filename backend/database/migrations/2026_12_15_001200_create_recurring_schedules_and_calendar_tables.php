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
        Schema::create('recurring_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 160);
            $table->enum('schedule_type', [
                'recurring_income',
                'recurring_expense',
                'loan_installment',
                'interest_payment',
                'rent',
                'utility_bill',
                'subscription',
                'insurance',
                'tax',
                'licensing',
                'renewal',
                'maturity',
                'one_time_event',
            ]);
            $table->enum('direction', ['inflow', 'outflow', 'neutral_reminder'])->default('outflow');
            $table->string('source_entity_type', 64)->nullable();
            $table->unsignedBigInteger('source_entity_id')->nullable();
            $table->enum('auto_post_mode', ['manual_confirm', 'auto_post_on_due'])->default('manual_confirm');
            $table->unsignedTinyInteger('reminder_days_before')->default(3);
            $table->enum('status', ['active', 'paused', 'ended', 'cancelled'])->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status'], 'idx_rec_sched_user_status');
            $table->index(['user_id', 'source_entity_type', 'source_entity_id'], 'idx_rec_sched_source');
        });

        Schema::create('recurring_schedule_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recurring_schedule_id')->constrained('recurring_schedules')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->date('effective_from_date');
            $table->date('effective_to_date')->nullable();
            $table->decimal('expected_amount', 19, 4)->default('0.0000');
            $table->char('currency_code', 3);
            $table->foreignId('financial_account_id')->nullable()->constrained('financial_accounts')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->enum('recurrence_frequency', [
                'once',
                'daily',
                'weekly',
                'biweekly',
                'monthly',
                'quarterly',
                'semi_annual',
                'annual',
                'custom_days',
                'custom_months',
            ]);
            $table->unsignedSmallInteger('interval_count')->default(1);
            $table->unsignedTinyInteger('day_of_month')->nullable();
            $table->unsignedTinyInteger('day_of_week')->nullable();
            $table->unsignedInteger('end_after_occurrences')->nullable();
            $table->date('end_date')->nullable();
            $table->enum('weekend_shift_rule', ['none', 'previous_business_day', 'next_business_day'])->default('none');
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->unique(['recurring_schedule_id', 'version_number'], 'uq_rec_sched_ver_num');
            $table->index(['user_id', 'recurring_schedule_id', 'effective_from_date'], 'idx_rec_sched_ver_eff');
        });

        Schema::create('schedule_occurrences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recurring_schedule_id')->constrained('recurring_schedules')->restrictOnDelete();
            $table->foreignId('recurring_schedule_version_id')->constrained('recurring_schedule_versions')->restrictOnDelete();
            $table->unsignedInteger('occurrence_number');
            $table->date('due_date');
            $table->decimal('expected_amount', 19, 4)->default('0.0000');
            $table->char('currency_code', 3);
            $table->decimal('actual_amount', 19, 4)->nullable();
            $table->date('actual_date')->nullable();
            $table->foreignId('linked_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->enum('status', ['upcoming', 'due', 'overdue', 'completed', 'skipped', 'cancelled'])->default('upcoming');
            $table->boolean('is_manual_override')->default(false);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->unique(['recurring_schedule_id', 'due_date', 'occurrence_number'], 'uq_sched_occ_unique');
            $table->index(['user_id', 'due_date', 'status'], 'idx_sched_occ_user_due_status');
            $table->index(['user_id', 'status', 'due_date'], 'idx_sched_occ_user_status_due');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE recurring_schedule_versions ADD CONSTRAINT chk_rsv_expected_non_neg CHECK (expected_amount >= 0)');
            DB::statement('ALTER TABLE recurring_schedule_versions ADD CONSTRAINT chk_rsv_interval_pos CHECK (interval_count >= 1)');
            DB::statement('ALTER TABLE schedule_occurrences ADD CONSTRAINT chk_so_expected_non_neg CHECK (expected_amount >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_occurrences');
        Schema::dropIfExists('recurring_schedule_versions');
        Schema::dropIfExists('recurring_schedules');
    }
};
