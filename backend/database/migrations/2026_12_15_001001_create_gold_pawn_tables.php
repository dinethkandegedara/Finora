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
        Schema::create('pawn_pledges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('liability_id')->unique()->constrained('liabilities')->restrictOnDelete();
            $table->string('lender_name', 140);
            $table->string('branch_name', 140)->nullable();
            $table->string('ticket_number', 80);
            $table->date('pawn_date');
            $table->date('renewal_due_date')->nullable();
            $table->date('maturity_date');
            $table->decimal('total_gross_weight_grams', 12, 4);
            $table->decimal('total_net_gold_weight_grams', 12, 4);
            $table->decimal('assessed_gold_value', 19, 4)->nullable();
            $table->unsignedSmallInteger('minimum_interest_days')->default(0);
            $table->enum('redemption_status', ['active', 'renewed', 'redeemed', 'forfeited'])->default('active');
            $table->date('redeemed_at')->nullable();
            $table->string('receipt_reference', 120)->nullable();
            $table->unsignedBigInteger('linked_asset_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'redemption_status', 'maturity_date'], 'pawn_pledges_user_status_mat_idx');
            $table->index(['user_id', 'ticket_number'], 'pawn_pledges_user_ticket_idx');
        });

        Schema::create('pawn_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('pawn_pledge_id')->constrained('pawn_pledges')->cascadeOnDelete();
            $table->string('item_description', 180);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('karat_purity', 5, 2);
            $table->decimal('gross_weight_grams', 12, 4);
            $table->decimal('stone_deduction_grams', 12, 4)->default('0.0000');
            $table->decimal('net_gold_weight_grams', 12, 4);
            $table->decimal('assessed_value', 19, 4)->nullable();
            $table->unsignedBigInteger('linked_asset_id')->nullable();
            $table->timestamps();
        });

        Schema::create('pawn_renewals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('pawn_pledge_id')->constrained('pawn_pledges')->restrictOnDelete();
            $table->foreignId('liability_payment_id')->nullable()->constrained('liability_payments')->nullOnDelete();
            $table->date('renewal_date');
            $table->string('previous_ticket_number', 80);
            $table->string('new_ticket_number', 80);
            $table->date('previous_maturity_date');
            $table->date('new_maturity_date');
            $table->decimal('interest_paid', 19, 4)->default('0.0000');
            $table->decimal('principal_reduced', 19, 4)->default('0.0000');
            $table->decimal('renewal_fee_paid', 19, 4)->default('0.0000');
            $table->decimal('new_principal_balance', 19, 4);
            $table->string('receipt_reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'pawn_pledge_id', 'renewal_date'], 'pawn_renewals_user_pledge_date_idx');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE pawn_pledges ADD CONSTRAINT chk_pawn_pledges_gross_pos CHECK (total_gross_weight_grams > 0)');
            DB::statement('ALTER TABLE pawn_pledges ADD CONSTRAINT chk_pawn_pledges_net_pos CHECK (total_net_gold_weight_grams > 0)');
            DB::statement('ALTER TABLE pawn_pledges ADD CONSTRAINT chk_pawn_pledges_net_le_gross CHECK (total_net_gold_weight_grams <= total_gross_weight_grams)');
            DB::statement('ALTER TABLE pawn_items ADD CONSTRAINT chk_pawn_items_gross_pos CHECK (gross_weight_grams > 0)');
            DB::statement('ALTER TABLE pawn_items ADD CONSTRAINT chk_pawn_items_net_pos CHECK (net_gold_weight_grams > 0)');
            DB::statement('ALTER TABLE pawn_items ADD CONSTRAINT chk_pawn_items_net_le_gross CHECK (net_gold_weight_grams <= gross_weight_grams)');
            DB::statement('ALTER TABLE pawn_items ADD CONSTRAINT chk_pawn_items_karat_range CHECK (karat_purity > 0 AND karat_purity <= 24)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pawn_renewals');
        Schema::dropIfExists('pawn_items');
        Schema::dropIfExists('pawn_pledges');
    }
};
