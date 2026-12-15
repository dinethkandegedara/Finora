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
        Schema::create('income_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 140);
            $table->enum('activity_type', [
                'gig_work',
                'ride_hailing',
                'food_delivery',
                'freelancing',
                'rental',
                'personal_project',
                'other',
            ]);
            $table->char('currency_code', 3);
            $table->foreignId('linked_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->enum('status', ['active', 'paused', 'archived'])->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['user_id', 'status'], 'idx_inc_act_user_status');
        });

        Schema::create('activity_summaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('income_activity_id')->constrained('income_activities')->cascadeOnDelete();
            $table->date('period_start_date');
            $table->date('period_end_date');
            $table->decimal('gross_revenue', 19, 4)->default('0.0000');
            $table->decimal('operating_costs', 19, 4)->default('0.0000');
            $table->decimal('distance_km', 12, 2)->nullable();
            $table->decimal('working_hours', 8, 2)->nullable();
            $table->unsignedInteger('trip_or_job_count')->nullable();
            $table->foreignId('linked_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'income_activity_id', 'period_start_date'], 'idx_act_sum_user_act_date');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE activity_summaries ADD CONSTRAINT chk_as_rev_non_neg CHECK (gross_revenue >= 0)');
            DB::statement('ALTER TABLE activity_summaries ADD CONSTRAINT chk_as_cost_non_neg CHECK (operating_costs >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_summaries');
        Schema::dropIfExists('income_activities');
    }
};
