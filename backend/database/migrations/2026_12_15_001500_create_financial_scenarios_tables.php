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
        Schema::create('financial_scenarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 140);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('horizon_days')->default(90);
            $table->timestamps();

            $table->index(['user_id', 'created_at'], 'idx_fin_scenarios_user');
        });

        Schema::create('scenario_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('financial_scenario_id')->constrained('financial_scenarios')->cascadeOnDelete();
            $table->string('title', 140);
            $table->enum('direction', ['inflow', 'outflow']);
            $table->decimal('amount', 19, 4);
            $table->enum('frequency', ['once', 'monthly'])->default('once');
            $table->date('effective_date');
            $table->timestamps();

            $table->index(['user_id', 'financial_scenario_id'], 'idx_scen_adj_user_scen');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE scenario_adjustments ADD CONSTRAINT chk_sa_amount_pos CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('scenario_adjustments');
        Schema::dropIfExists('financial_scenarios');
    }
};
