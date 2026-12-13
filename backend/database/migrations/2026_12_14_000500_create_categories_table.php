<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('ledger_account_id')->unique()->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->enum('domain_type', ['income', 'expense', 'asset', 'liability']);
            $table->string('name', 100);
            $table->string('slug', 120);
            $table->string('icon_key', 64)->default('zmdi-label');
            $table->string('color_token', 32)->default('#14b6ff');
            $table->string('description', 255)->nullable();
            $table->unsignedTinyInteger('depth')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_archived')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'domain_type', 'slug'], 'uq_categories_user_domain_slug');
            $table->index(['user_id', 'domain_type', 'is_archived', 'sort_order'], 'idx_categories_user_domain_sort');
            $table->index(['user_id', 'parent_id'], 'idx_categories_user_parent');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
