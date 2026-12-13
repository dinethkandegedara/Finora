<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table): void {
            $table->char('code', 2)->primary();
            $table->string('name', 120);
            $table->char('default_currency_code', 3)->nullable();
            $table->unsignedTinyInteger('default_fy_start_month')->default(1);
            $table->unsignedTinyInteger('default_fy_start_day')->default(1);
            $table->string('default_locale', 16)->default('en-US');
            $table->string('default_timezone', 64)->default('UTC');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->foreign('default_currency_code')
                ->references('code')
                ->on('currencies')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('countries');
    }
};
