<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->char('from_currency_code', 3);
            $table->char('to_currency_code', 3);
            $table->decimal('rate', 24, 10);
            $table->date('rate_date');
            $table->enum('source', ['manual', 'system_feed'])->default('manual');
            $table->timestamps();

            $table->foreign('from_currency_code')
                ->references('code')
                ->on('currencies')
                ->restrictOnDelete();
            $table->foreign('to_currency_code')
                ->references('code')
                ->on('currencies')
                ->restrictOnDelete();

            $table->unique(
                ['user_id', 'from_currency_code', 'to_currency_code', 'rate_date'],
                'uq_exchange_rates_user_pair_date',
            );
            $table->index(
                ['from_currency_code', 'to_currency_code', 'rate_date'],
                'idx_exchange_rates_global_lookup',
            );
            $table->index(
                ['user_id', 'from_currency_code', 'to_currency_code', 'rate_date'],
                'idx_exchange_rates_user_lookup',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
