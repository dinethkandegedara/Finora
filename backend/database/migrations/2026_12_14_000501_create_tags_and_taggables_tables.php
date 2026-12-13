<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 64);
            $table->string('slug', 80);
            $table->enum('tag_kind', ['tag', 'label'])->default('tag');
            $table->string('color_token', 32)->default('#7934f3');
            $table->string('icon_key', 64)->nullable();
            $table->boolean('is_archived')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'slug'], 'uq_tags_user_slug');
            $table->index(['user_id', 'tag_kind', 'is_archived'], 'idx_tags_user_kind_archived');
        });

        Schema::create('taggables', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->string('taggable_type', 80);
            $table->unsignedBigInteger('taggable_id');
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['tag_id', 'taggable_type', 'taggable_id'], 'pk_taggables');
            $table->index(['user_id', 'taggable_type', 'taggable_id'], 'idx_taggables_user_morph');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('taggables');
        Schema::dropIfExists('tags');
    }
};
