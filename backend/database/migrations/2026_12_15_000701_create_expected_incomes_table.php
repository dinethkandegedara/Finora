<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expected_incomes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('income_source_id')->constrained('income_sources')->restrictOnDelete();
            $table->string('title', 160);
            $table->date('expected_date');
            $table->char('currency_code', 3);
            $table->decimal('expected_gross_amount', 19, 4);
            $table->decimal('expected_net_amount', 19, 4);
            $table->decimal('received_net_amount', 19, 4)->default('0.0000');
            $table->unsignedTinyInteger('probability_percent')->default(100);
            $table->enum('status', [
                'expected',
                'partially_received',
                'received',
                'overdue',
                'cancelled',
            ])->default('expected');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('currency_code')
                ->references('code')
                ->on('currencies')
                ->restrictOnDelete();

            $table->index(['user_id', 'status', 'expected_date'], 'expected_incomes_user_status_date_idx');
        });

        Schema::table('income_records', function (Blueprint $table): void {
            $table->foreignId('expected_income_id')
                ->nullable()
                ->after('transaction_id')
                ->constrained('expected_incomes')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('income_records', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('expected_income_id');
        });

        Schema::dropIfExists('expected_incomes');
    }
};
