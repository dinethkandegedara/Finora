<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('alert_type', 48);
            $table->boolean('in_app_enabled')->default(true);
            $table->boolean('email_enabled')->default(false);
            $table->string('quiet_hours_start', 5)->nullable();
            $table->string('quiet_hours_end', 5)->nullable();
            $table->json('threshold_json')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'alert_type'], 'notif_prefs_user_type_uniq');
        });

        Schema::create('financial_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('alert_type', 48);
            $table->string('severity', 16)->default('info');
            $table->string('title', 180);
            $table->text('body');
            $table->string('dedup_key', 160);
            $table->string('entity_type', 64)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('action_url', 255)->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'dedup_key'], 'fin_alerts_user_dedup_uniq');
            $table->index(['user_id', 'read_at', 'created_at'], 'fin_alerts_user_read_idx');
        });

        Schema::create('automation_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);
            $table->json('conditions_json');
            $table->json('actions_json');
            $table->unsignedInteger('execution_count')->default(0);
            $table->timestamp('last_executed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_active', 'priority'], 'auto_rules_user_active_prio_idx');
        });

        Schema::create('automation_execution_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('automation_rule_id')->constrained('automation_rules')->cascadeOnDelete();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->string('status', 24)->default('applied');
            $table->json('applied_actions_json')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'automation_rule_id', 'created_at'], 'auto_exec_logs_rule_idx');
        });

        Schema::create('scheduled_report_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('report_type', 48);
            $table->string('cadence', 24)->default('monthly');
            $table->string('format', 16)->default('pdf');
            $table->boolean('is_active')->default(true);
            $table->timestamp('next_run_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_active'], 'sched_report_subs_user_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_report_subscriptions');
        Schema::dropIfExists('automation_execution_logs');
        Schema::dropIfExists('automation_rules');
        Schema::dropIfExists('financial_alerts');
        Schema::dropIfExists('notification_preferences');
    }
};
