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
        Schema::create('financial_safety_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->decimal('min_liquid_balance_base', 19, 4)->default('0.0000');
            $table->unsignedTinyInteger('warning_buffer_days')->default(14);
            $table->decimal('max_debt_to_income_percent', 5, 2)->default('40.00');
            $table->unsignedTinyInteger('min_emergency_months')->default(3);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE financial_safety_rules ADD CONSTRAINT chk_fsr_min_liq_non_neg CHECK (min_liquid_balance_base >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_safety_rules');
    }
};
