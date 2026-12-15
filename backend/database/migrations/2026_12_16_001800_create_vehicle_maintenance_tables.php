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
        Schema::create('vehicle_service_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->enum('service_type', [
                'engine_oil',
                'filters',
                'chain_sprockets',
                'tyres',
                'brake_pads',
                'bearings',
                'cables',
                'routine_servicing',
                'major_repair',
                'insurance',
                'licensing',
                'accident',
                'other',
            ]);
            $table->date('service_date');
            $table->decimal('odometer_km', 12, 2)->nullable();
            $table->decimal('cost_amount', 19, 4)->default('0.0000');
            $table->string('service_provider', 140)->nullable();
            $table->foreignId('linked_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'vehicle_id', 'service_date'], 'idx_veh_srv_user_veh_date');
        });

        Schema::create('vehicle_component_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->string('component_type', 40);
            $table->decimal('interval_km', 12, 2)->nullable();
            $table->unsignedSmallInteger('interval_months')->nullable();
            $table->decimal('estimated_replacement_cost', 19, 4)->default('0.0000');
            $table->decimal('last_serviced_km', 12, 2)->default('0.00');
            $table->date('last_serviced_date')->nullable();
            $table->timestamps();

            $table->unique(['vehicle_id', 'component_type'], 'uq_veh_comp_rule');
            $table->index(['user_id', 'vehicle_id'], 'idx_veh_comp_user_veh');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE vehicle_service_records ADD CONSTRAINT chk_vsr_cost_non_neg CHECK (cost_amount >= 0)');
            DB::statement('ALTER TABLE vehicle_component_rules ADD CONSTRAINT chk_vcr_est_non_neg CHECK (estimated_replacement_cost >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_component_rules');
        Schema::dropIfExists('vehicle_service_records');
    }
};
