<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('transaction_type', 32);
            $table->foreignId('financial_account_id')->nullable()->constrained('financial_accounts')->nullOnDelete();
            $table->foreignId('counter_account_id')->nullable()->constrained('financial_accounts')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->decimal('default_amount', 19, 4)->nullable();
            $table->char('currency_code', 3)->nullable();
            $table->string('payee', 160)->nullable();
            $table->string('description', 255)->nullable();
            $table->text('notes')->nullable();
            $table->json('default_splits_json')->nullable();
            $table->json('default_tag_ids')->nullable();
            $table->unsignedInteger('usage_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'usage_count', 'name'], 'idx_txn_templates_user_usage');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_templates');
    }
};
