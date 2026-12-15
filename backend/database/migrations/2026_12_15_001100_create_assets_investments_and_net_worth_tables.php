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
        Schema::create('assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('ledger_account_id')->unique()->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('linked_financial_account_id')->nullable()->constrained('financial_accounts')->restrictOnDelete();
            $table->string('name', 140);
            $table->enum('asset_type', [
                'vehicle', 'property', 'gold_jewellery', 'stock', 'bond',
                'mutual_fund', 'cryptocurrency', 'business_ownership', 'equipment', 'other_valuable',
            ]);
            $table->char('currency_code', 3);
            $table->date('acquisition_date');
            $table->decimal('acquisition_cost', 19, 4);
            $table->decimal('current_valuation', 19, 4);
            $table->date('last_valued_at');
            $table->decimal('ownership_percentage', 6, 3)->default('100.000');
            $table->enum('depreciation_method', ['none', 'straight_line', 'declining_balance'])->default('none');
            $table->unsignedInteger('useful_life_months')->nullable();
            $table->decimal('salvage_value', 19, 4)->default('0.0000');
            $table->boolean('is_liquid')->default(false);
            $table->enum('pledge_status', ['free', 'pledged'])->default('free');
            $table->enum('status', ['active', 'disposed', 'archived'])->default('active');
            $table->date('disposed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['user_id', 'status', 'asset_type'], 'assets_user_status_type_idx');
        });

        Schema::create('asset_valuations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->date('valuation_date');
            $table->decimal('valued_amount', 19, 4);
            $table->enum('valuation_method', ['acquisition', 'manual', 'straight_line', 'declining_balance', 'market_quote']);
            $table->string('notes', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'asset_id', 'valuation_date'], 'asset_val_user_asset_date_idx');
        });

        Schema::create('investment_holdings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('asset_id')->unique()->constrained('assets')->cascadeOnDelete();
            $table->string('ticker_symbol', 32)->nullable();
            $table->string('exchange_name', 64)->nullable();
            $table->enum('cost_basis_method', ['fifo', 'weighted_average'])->default('fifo');
            $table->decimal('total_quantity', 24, 10)->default('0.0000000000');
            $table->decimal('average_unit_cost', 24, 8)->default('0.00000000');
            $table->decimal('latest_unit_price', 24, 8)->default('0.00000000');
            $table->timestamp('price_updated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('investment_lots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('investment_holding_id')->constrained('investment_holdings')->cascadeOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->restrictOnDelete();
            $table->date('lot_date');
            $table->decimal('quantity', 24, 10);
            $table->decimal('remaining_quantity', 24, 10);
            $table->decimal('unit_cost', 24, 8);
            $table->decimal('fees_amount', 19, 4)->default('0.0000');
            $table->timestamps();

            $table->index(['user_id', 'investment_holding_id', 'lot_date'], 'inv_lots_user_holding_date_idx');
        });

        Schema::create('net_worth_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('snapshot_date');
            $table->char('base_currency_code', 3);
            $table->decimal('liquid_accounts_base', 19, 4);
            $table->decimal('investments_base', 19, 4);
            $table->decimal('physical_assets_base', 19, 4);
            $table->decimal('receivables_base', 19, 4);
            $table->decimal('total_assets_base', 19, 4);
            $table->decimal('total_liabilities_base', 19, 4);
            $table->decimal('net_worth_base', 19, 4);
            $table->decimal('liquid_net_worth_base', 19, 4);
            $table->json('breakdown_json')->nullable();
            $table->timestamps();

            $table->foreign('base_currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->unique(['user_id', 'snapshot_date'], 'nw_snapshots_user_date_unique');
            $table->index(['user_id', 'snapshot_date'], 'nw_snapshots_user_date_idx');
        });

        // Wire nullable FKs from liabilities and pawn_pledges to assets(id)
        Schema::table('liabilities', function (Blueprint $table): void {
            $table->foreign('linked_asset_id', 'liabilities_linked_asset_fk')
                ->references('id')
                ->on('assets')
                ->nullOnDelete();
        });

        Schema::table('pawn_pledges', function (Blueprint $table): void {
            $table->foreign('linked_asset_id', 'pawn_pledges_linked_asset_fk')
                ->references('id')
                ->on('assets')
                ->nullOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE assets ADD CONSTRAINT chk_assets_ownership_range CHECK (ownership_percentage > 0 AND ownership_percentage <= 100)');
            DB::statement('ALTER TABLE assets ADD CONSTRAINT chk_assets_acq_cost_nonneg CHECK (acquisition_cost >= 0)');
            DB::statement('ALTER TABLE assets ADD CONSTRAINT chk_assets_curr_val_nonneg CHECK (current_valuation >= 0)');
            DB::statement('ALTER TABLE assets ADD CONSTRAINT chk_assets_salvage_nonneg CHECK (salvage_value >= 0)');
        }
    }

    public function down(): void
    {
        Schema::table('pawn_pledges', function (Blueprint $table): void {
            $table->dropForeign('pawn_pledges_linked_asset_fk');
        });
        Schema::table('liabilities', function (Blueprint $table): void {
            $table->dropForeign('liabilities_linked_asset_fk');
        });

        Schema::dropIfExists('net_worth_snapshots');
        Schema::dropIfExists('investment_lots');
        Schema::dropIfExists('investment_holdings');
        Schema::dropIfExists('asset_valuations');
        Schema::dropIfExists('assets');
    }
};
