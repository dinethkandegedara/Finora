<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('financial_account_id')->constrained('financial_accounts')->restrictOnDelete();
            $table->string('original_filename', 255);
            $table->string('storage_path', 255);
            $table->enum('status', [
                'uploaded',
                'mapped',
                'previewed',
                'processing',
                'completed',
                'failed',
                'rolled_back',
            ])->default('uploaded');
            $table->json('column_mapping_json')->nullable();
            $table->json('options_json')->nullable();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'created_at'], 'idx_import_batches_user_created');
        });

        Schema::create('import_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->json('raw_data_json');
            $table->json('normalized_json')->nullable();
            $table->enum('status', ['valid', 'duplicate', 'error', 'imported', 'skipped'])->default('valid');
            $table->json('error_messages_json')->nullable();
            $table->unsignedBigInteger('matched_transaction_id')->nullable();
            $table->unsignedBigInteger('created_transaction_id')->nullable();
            $table->timestamps();

            $table->index(['import_batch_id', 'status', 'row_number'], 'idx_import_rows_batch_status_num');
        });

        Schema::table('transactions', function (Blueprint $table): void {
            $table->foreign('import_batch_id')
                ->references('id')
                ->on('import_batches')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropForeign(['import_batch_id']);
        });
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('import_batches');
    }
};
