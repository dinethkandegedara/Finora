<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('session_identifier', 128)->unique();
            $table->enum('session_type', ['web', 'api_token'])->default('web');
            $table->string('device_label', 150)->default('Unknown Device');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('last_active_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'revoked_at', 'last_active_at'], 'idx_user_sessions_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_sessions');
    }
};
