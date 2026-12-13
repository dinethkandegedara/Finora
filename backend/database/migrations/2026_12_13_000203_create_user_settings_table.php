<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('locale', 16)->default('en');
            $table->string('timezone', 64)->default('UTC');
            $table->string('date_format', 16)->default('Y-m-d');
            $table->string('theme_preference', 24)->default('theme1');
            $table->boolean('privacy_blur_default')->default(false);
            $table->boolean('ai_insights_enabled')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_settings');
    }
};
