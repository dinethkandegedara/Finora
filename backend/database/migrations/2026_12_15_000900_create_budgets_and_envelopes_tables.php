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
        Schema::create('budgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->enum('methodology', ['category', 'zero_based', 'envelope', 'percentage', 'flexible'])
                ->default('category');
            $table->enum('cadence', ['weekly', 'monthly', 'custom_cycle'])->default('monthly');
            $table->unsignedTinyInteger('cycle_start_day')->default(1);
            $table->char('currency_code', 3);
            $table->enum('default_rollover_mode', ['reset', 'carry_positive', 'carry_both', 'sweep_to_savings'])
                ->default('reset');
            $table->json('percentage_rules_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['user_id', 'is_active'], 'budgets_user_active_idx');
        });

        Schema::create('budget_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('budget_id')->constrained('budgets')->cascadeOnDelete();
            $table->string('period_label', 40);
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('expected_income_amount', 19, 4)->default('0.0000');
            $table->decimal('total_allocated_amount', 19, 4)->default('0.0000');
            $table->enum('status', ['draft', 'active', 'closed'])->default('active');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['budget_id', 'start_date'], 'budget_periods_budget_start_unique');
            $table->index(['user_id', 'status', 'start_date'], 'budget_periods_user_status_start_idx');
        });

        Schema::create('budget_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('budget_period_id')->constrained('budget_periods')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->enum('allocation_group', ['needs', 'wants', 'savings', 'emergency', 'debt', 'flexible', 'other'])
                ->default('other');
            $table->string('label', 120)->nullable();
            $table->decimal('planned_amount', 19, 4)->default('0.0000');
            $table->decimal('rollover_in_amount', 19, 4)->default('0.0000');
            $table->enum('rollover_mode_override', ['reset', 'carry_positive', 'carry_both', 'sweep_to_savings'])
                ->nullable();
            $table->unsignedTinyInteger('alert_threshold_percent')->default(80);
            $table->timestamps();

            $table->index(['user_id', 'budget_period_id', 'category_id'], 'budget_alloc_user_period_cat_idx');
        });

        Schema::create('budget_envelopes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('budget_id')->constrained('budgets')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->decimal('current_balance', 19, 4)->default('0.0000');
            $table->decimal('target_balance', 19, 4)->nullable();
            $table->string('color_token', 32)->nullable();
            $table->string('icon_key', 64)->nullable();
            $table->boolean('is_archived')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'budget_id', 'is_archived'], 'budget_envelopes_user_budget_arch_idx');
        });

        Schema::create('envelope_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('budget_envelope_id')->constrained('budget_envelopes')->restrictOnDelete();
            $table->foreignId('counter_envelope_id')->nullable()->constrained('budget_envelopes')->restrictOnDelete();
            $table->foreignId('budget_period_id')->nullable()->constrained('budget_periods')->nullOnDelete();
            $table->enum('movement_type', ['fund', 'reallocate_in', 'reallocate_out', 'spend_sync', 'rollover', 'release']);
            $table->decimal('amount', 19, 4);
            $table->date('movement_date');
            $table->string('memo', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'budget_envelope_id', 'movement_date'], 'envelope_mov_user_env_date_idx');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE budget_periods ADD CONSTRAINT chk_budget_periods_dates CHECK (end_date >= start_date)');
            DB::statement('ALTER TABLE budget_allocations ADD CONSTRAINT chk_budget_allocations_planned_nonneg CHECK (planned_amount >= 0)');
            DB::statement('ALTER TABLE envelope_movements ADD CONSTRAINT chk_envelope_movements_amount_positive CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('envelope_movements');
        Schema::dropIfExists('budget_envelopes');
        Schema::dropIfExists('budget_allocations');
        Schema::dropIfExists('budget_periods');
        Schema::dropIfExists('budgets');
    }
};
