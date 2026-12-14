<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->string('source_module', 40)->nullable()->after('import_batch_id');
            $table->unsignedBigInteger('source_record_id')->nullable()->after('source_module');

            $table->index(['user_id', 'source_module', 'source_record_id'], 'idx_txn_user_source_module_record');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropIndex('idx_txn_user_source_module_record');
            $table->dropColumn(['source_module', 'source_record_id']);
        });
    }
};
