<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('idempotency_key', 128);
            $table->char('endpoint_hash', 64);
            $table->char('request_payload_hash', 64);
            $table->unsignedSmallInteger('response_status');
            $table->longText('response_body');
            $table->timestamp('expires_at')->index();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'idempotency_key', 'endpoint_hash'], 'uq_idempotency_user_key_endpoint');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_records');
    }
};
