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
        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('linked_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->string('name', 140);
            $table->enum('vehicle_type', ['motorcycle', 'scooter', 'car', 'van', 'three_wheeler', 'bicycle', 'truck']);
            $table->string('registration_number', 40)->nullable();
            $table->string('make_model', 120)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->char('currency_code', 3);
            $table->decimal('current_odometer_km', 12, 2)->default('0.00');
            $table->enum('fuel_type', ['petrol', 'diesel', 'electric', 'hybrid', 'cng'])->default('petrol');
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['user_id', 'created_at'], 'idx_vehicles_user');
        });

        Schema::create('odometer_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->date('recorded_date');
            $table->decimal('odometer_km', 12, 2);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'vehicle_id', 'recorded_date'], 'idx_odo_user_veh_date');
        });

        Schema::create('fuel_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->date('fill_date');
            $table->decimal('odometer_km', 12, 2);
            $table->decimal('liters', 10, 3);
            $table->decimal('total_cost', 19, 4);
            $table->boolean('is_full_tank')->default(true);
            $table->foreignId('linked_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'vehicle_id', 'fill_date'], 'idx_fuel_user_veh_date');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE vehicles ADD CONSTRAINT chk_veh_odo_non_neg CHECK (current_odometer_km >= 0)');
            DB::statement('ALTER TABLE fuel_logs ADD CONSTRAINT chk_fuel_liters_pos CHECK (liters > 0)');
            DB::statement('ALTER TABLE fuel_logs ADD CONSTRAINT chk_fuel_cost_non_neg CHECK (total_cost >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_logs');
        Schema::dropIfExists('odometer_logs');
        Schema::dropIfExists('vehicles');
    }
};
