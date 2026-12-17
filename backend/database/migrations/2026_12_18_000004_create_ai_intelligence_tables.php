<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_insights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('insight_type', 48);
            $table->string('severity', 16)->default('info');
            $table->string('title', 180);
            $table->text('summary');
            $table->json('citations_json')->nullable();
            $table->string('dedup_key', 160);
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'dedup_key'], 'fin_insights_user_dedup_uniq');
            $table->index(['user_id', 'created_at'], 'fin_insights_user_created_idx');
        });

        Schema::create('ai_conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 160)->default('Financial Assistant');
            $table->unsignedInteger('message_count')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'updated_at'], 'ai_conv_user_updated_idx');
        });

        Schema::create('ai_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('ai_conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->string('role', 16); // user | assistant
            $table->text('content');
            $table->json('citations_json')->nullable();
            $table->string('provider', 32)->default('deterministic_fallback');
            $table->unsignedInteger('tokens_used')->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['ai_conversation_id', 'created_at'], 'ai_msgs_conv_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
        Schema::dropIfExists('financial_insights');
    }
};
