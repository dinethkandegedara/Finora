<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared_expense_splits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('transaction_id')->constrained('transactions')->restrictOnDelete();
            $table->string('participant_name', 120);
            $table->string('participant_contact', 160)->nullable();
            $table->decimal('share_amount', 19, 4);
            $table->decimal('reimbursed_amount', 19, 4)->default('0.0000');
            $table->decimal('base_share_amount', 19, 4);
            $table->enum('status', ['pending', 'partial', 'settled', 'forgiven'])->default('pending');
            $table->date('due_date')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'participant_name'], 'shared_splits_user_status_participant_idx');
            $table->index(['user_id', 'transaction_id'], 'shared_splits_user_txn_idx');
        });

        Schema::create('expense_reimbursements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('shared_expense_split_id')->constrained('shared_expense_splits')->restrictOnDelete();
            $table->foreignId('transaction_id')->constrained('transactions')->restrictOnDelete();
            $table->date('received_date');
            $table->decimal('amount', 19, 4);
            $table->decimal('base_amount', 19, 4);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'shared_expense_split_id'], 'expense_reimb_user_split_idx');
            $table->index(['user_id', 'received_date'], 'expense_reimb_user_date_idx');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE shared_expense_splits ADD CONSTRAINT chk_shared_splits_amount_positive CHECK (share_amount > 0)');
            DB::statement('ALTER TABLE expense_reimbursements ADD CONSTRAINT chk_expense_reimb_amount_positive CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_reimbursements');
        Schema::dropIfExists('shared_expense_splits');
    }
};
