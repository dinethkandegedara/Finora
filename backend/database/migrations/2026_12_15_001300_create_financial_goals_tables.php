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
        Schema::create('financial_goals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 140);
            $table->enum('goal_type', [
                'emergency_fund',
                'short_term_savings',
                'long_term_savings',
                'purchase',
                'education',
                'vehicle',
                'property',
                'retirement',
                'debt_free',
            ]);
            $table->char('currency_code', 3);
            $table->decimal('target_amount', 19, 4);
            $table->decimal('current_amount', 19, 4)->default('0.0000');
            $table->date('target_date')->nullable();
            $table->unsignedTinyInteger('priority')->default(3);
            $table->decimal('planned_monthly_contribution', 19, 4)->nullable();
            $table->foreignId('linked_liability_id')->nullable()->constrained('liabilities')->nullOnDelete();
            $table->unsignedTinyInteger('emergency_months_target')->nullable();
            $table->string('icon_key', 64)->default('zmdi-flag');
            $table->string('color_token', 32)->default('#04b962');
            $table->enum('status', ['active', 'paused', 'completed', 'cancelled'])->default('active');
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['user_id', 'status', 'priority', 'target_date'], 'idx_goals_user_status_prio_date');
        });

        Schema::create('goal_funding_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('financial_goal_id')->constrained('financial_goals')->cascadeOnDelete();
            $table->foreignId('financial_account_id')->constrained('financial_accounts')->restrictOnDelete();
            $table->decimal('earmarked_amount', 19, 4)->default('0.0000');
            $table->timestamps();

            $table->unique(['financial_goal_id', 'financial_account_id'], 'uq_goal_funding_acct');
            $table->index(['user_id', 'financial_account_id'], 'idx_goal_funding_user_acct');
        });

        Schema::create('goal_contributions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('financial_goal_id')->constrained('financial_goals')->restrictOnDelete();
            $table->foreignId('financial_account_id')->nullable()->constrained('financial_accounts')->restrictOnDelete();
            $table->foreignId('linked_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->enum('contribution_type', [
                'earmark',
                'release',
                'transfer_contribution',
                'interest_credit',
                'adjustment',
            ]);
            $table->decimal('amount', 19, 4);
            $table->date('contribution_date');
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'financial_goal_id', 'contribution_date'], 'idx_goal_contrib_user_goal_date');
        });

        Schema::create('goal_milestones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('financial_goal_id')->constrained('financial_goals')->cascadeOnDelete();
            $table->string('title', 120);
            $table->decimal('target_amount', 19, 4);
            $table->decimal('target_percent', 6, 2)->nullable();
            $table->boolean('is_reached')->default(false);
            $table->timestamp('reached_at')->nullable();
            $table->boolean('is_system_default')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'financial_goal_id'], 'idx_goal_milestones_user_goal');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE financial_goals ADD CONSTRAINT chk_fg_target_pos CHECK (target_amount > 0)');
            DB::statement('ALTER TABLE financial_goals ADD CONSTRAINT chk_fg_current_non_neg CHECK (current_amount >= 0)');
            DB::statement('ALTER TABLE financial_goals ADD CONSTRAINT chk_fg_priority_range CHECK (priority BETWEEN 1 AND 5)');
            DB::statement('ALTER TABLE goal_funding_accounts ADD CONSTRAINT chk_gfa_earmarked_non_neg CHECK (earmarked_amount >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('goal_milestones');
        Schema::dropIfExists('goal_contributions');
        Schema::dropIfExists('goal_funding_accounts');
        Schema::dropIfExists('financial_goals');
    }
};
