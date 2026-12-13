<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorization_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedInteger('priority')->default(100);
            $table->enum('match_logic', ['all', 'any'])->default('all');
            $table->json('conditions_json');
            $table->foreignId('assign_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->json('assign_tag_ids')->nullable();
            $table->boolean('stop_on_match')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('hit_count')->default(0);
            $table->timestamp('last_matched_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_active', 'priority'], 'idx_cat_rules_user_active_priority');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categorization_rules');
    }
};
