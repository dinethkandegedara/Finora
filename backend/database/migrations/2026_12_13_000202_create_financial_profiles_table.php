<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->char('base_currency_code', 3)->default('USD');
            $table->unsignedTinyInteger('financial_year_start_month')->default(1);
            $table->unsignedTinyInteger('financial_year_start_day')->default(1);
            $table->enum('experience_mode', ['essential', 'balanced', 'advanced'])->default('essential');
            $table->string('default_rounding_mode', 16)->default('HALF_UP');
            $table->timestamps();

            $table->foreign('base_currency_code')
                ->references('code')
                ->on('currencies')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_profiles');
    }
};
