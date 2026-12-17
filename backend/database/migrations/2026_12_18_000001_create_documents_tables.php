<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->char('public_uuid', 36)->unique();
            $table->string('title', 180);
            $table->string('document_category', 32);
            $table->string('storage_disk', 32)->default('private');
            $table->string('storage_path', 512);
            $table->string('original_filename', 255);
            $table->string('detected_mime_type', 100);
            $table->unsignedBigInteger('file_size_bytes');
            $table->char('sha256_checksum', 64);
            $table->date('document_date')->nullable();
            $table->date('expires_at')->nullable();
            $table->string('reference_number', 80)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_archived')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'document_category', 'created_at'], 'fin_docs_user_cat_created_idx');
            $table->index(['user_id', 'expires_at'], 'fin_docs_user_expires_idx');
            $table->index(['user_id', 'sha256_checksum'], 'fin_docs_user_sha256_idx');
        });

        Schema::create('document_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('financial_document_id')->constrained('financial_documents')->cascadeOnDelete();
            $table->string('attachable_type', 64);
            $table->unsignedBigInteger('attachable_id');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(
                ['user_id', 'financial_document_id', 'attachable_type', 'attachable_id'],
                'doc_attachments_unique_link',
            );
            $table->index(['user_id', 'attachable_type', 'attachable_id'], 'doc_attachments_target_idx');
        });

        Schema::create('document_access_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('financial_document_id')->constrained('financial_documents')->cascadeOnDelete();
            $table->string('action', 24);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'financial_document_id', 'created_at'], 'doc_access_logs_doc_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_access_logs');
        Schema::dropIfExists('document_attachments');
        Schema::dropIfExists('financial_documents');
    }
};
