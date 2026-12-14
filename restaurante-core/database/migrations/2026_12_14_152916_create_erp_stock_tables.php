<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ERP-B: stock locations, suppliers, purchases with integral receipt (PR-09), lots with their own purchase
 * cost (PR-08), a signed movement ledger with a reconcilable balance projection, transfers, counts and
 * shortage exceptions (PR-07). Quantities use six decimals in the product's base unit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->boolean('stock_tracked')->default(false);
            $t->boolean('lot_tracked')->default(false);
            $t->boolean('expiry_required')->default(false);
        });
        DB::statement('ALTER TABLE products ADD CONSTRAINT product_stock_flags CHECK ((lot_tracked = 0 OR stock_tracked = 1) AND (expiry_required = 0 OR lot_tracked = 1))');

        Schema::create('stock_locations', function (Blueprint $t) {
            $this->scope($t);
            $t->string('code', 40);
            $t->string('name', 120);
            $t->enum('kind', ['warehouse', 'kitchen', 'bar', 'cold_room']);
            $t->boolean('active')->default(true);
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
        });
        Schema::create('suppliers', function (Blueprint $t) {
            $this->scope($t);
            $t->string('code', 40);
            $t->string('name', 160);
            $t->string('contact', 120)->nullable();
            $t->string('tax_id', 40)->nullable();
            $t->string('payment_terms', 200)->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
        });
        Schema::create('purchase_orders', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'purchase_orders', 'supplier_id', 'suppliers');
            $this->reference($t, 'purchase_orders', 'location_id', 'stock_locations');
            $t->enum('state', ['draft', 'submitted', 'approved', 'received', 'cancelled'])->default('draft');
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedInteger('version')->default(1);
            $t->date('expected_at')->nullable();
            $t->string('notes', 500)->nullable();
            $t->unsignedBigInteger('total_cents')->default(0);
            $this->reference($t, 'purchase_orders', 'created_by', 'users');
            foreach (['submitted_by', 'approved_by', 'received_by', 'cancelled_by'] as $column) {
                $this->reference($t, 'purchase_orders', $column, 'users', true);
                $t->timestamp(str_replace('_by', '_at', $column))->nullable();
            }
            $t->unsignedInteger('approved_revision')->nullable();
            $t->json('approved_snapshot')->nullable();
            $t->string('state_reason', 500)->nullable();
            $t->timestamps();
            $t->index(['establishment_id', 'state']);
        });
        Schema::create('purchase_lines', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'purchase_lines', 'purchase_order_id', 'purchase_orders');
            $this->reference($t, 'purchase_lines', 'product_id', 'products');
            // Lines of earlier revisions stay (receipts may refer to them); only current lines are edited and received.
            $t->unsignedInteger('revision')->default(1);
            $t->boolean('current')->default(true);
            $t->decimal('quantity', 18, 6);
            $t->decimal('unit_cost', 19, 6);
            $t->unsignedBigInteger('total_cents');
        });
        Schema::create('goods_receipts', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'goods_receipts', 'purchase_order_id', 'purchase_orders');
            $t->unsignedInteger('revision');
            $t->enum('state', ['divergent', 'confirmed']);
            $t->unsignedBigInteger('confirmed_purchase')->nullable()->storedAs("CASE WHEN state = 'confirmed' THEN purchase_order_id ELSE NULL END")->unique();
            $t->string('document_reference', 80);
            $t->string('notes', 500)->nullable();
            $this->reference($t, 'goods_receipts', 'received_by', 'users');
            $this->reference($t, 'goods_receipts', 'command_id', 'pos_commands');
            $t->timestamp('created_at');
        });
        Schema::create('stock_lots', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'stock_lots', 'product_id', 'products');
            $t->string('lot_code', 60)->nullable();
            $t->date('expires_at')->nullable();
            $t->enum('origin', ['receipt', 'opening', 'found']);
            $this->reference($t, 'stock_lots', 'supplier_id', 'suppliers', true);
            $this->reference($t, 'stock_lots', 'goods_receipt_id', 'goods_receipts', true);
            $t->decimal('unit_cost', 19, 6)->nullable();
            $t->timestamp('received_at');
            $this->reference($t, 'stock_lots', 'created_by', 'users');
            $t->index(['product_id', 'expires_at']);
        });
        Schema::create('goods_receipt_lines', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'goods_receipt_lines', 'goods_receipt_id', 'goods_receipts');
            $this->reference($t, 'goods_receipt_lines', 'purchase_line_id', 'purchase_lines');
            $t->decimal('quantity', 18, 6);
            $t->string('lot_code', 60)->nullable();
            $t->date('expires_at')->nullable();
            $this->reference($t, 'goods_receipt_lines', 'lot_id', 'stock_lots', true);
        });
        Schema::create('stock_balances', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'stock_balances', 'product_id', 'products');
            $this->reference($t, 'stock_balances', 'location_id', 'stock_locations');
            $this->reference($t, 'stock_balances', 'lot_id', 'stock_lots', true);
            $t->unsignedBigInteger('lot_key')->storedAs('IFNULL(lot_id, 0)');
            $t->decimal('quantity', 18, 6)->default(0);
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('updated_at')->nullable();
            $t->unique(['product_id', 'location_id', 'lot_key'], 'stock_balance_key');
        });
        Schema::create('stock_transfers', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'stock_transfers', 'product_id', 'products');
            $this->reference($t, 'stock_transfers', 'from_location_id', 'stock_locations');
            $this->reference($t, 'stock_transfers', 'to_location_id', 'stock_locations');
            $t->decimal('quantity', 18, 6);
            $t->string('reason', 500)->nullable();
            $this->reference($t, 'stock_transfers', 'actor_id', 'users');
            $this->reference($t, 'stock_transfers', 'command_id', 'pos_commands');
            $t->timestamp('created_at');
        });
        Schema::create('shortage_cases', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'shortage_cases', 'product_id', 'products');
            $this->reference($t, 'shortage_cases', 'location_id', 'stock_locations');
            $t->decimal('quantity', 18, 6);
            $t->string('source', 80);
            $t->enum('state', ['open', 'resolved'])->default('open');
            $t->unsignedInteger('version')->default(1);
            $this->reference($t, 'shortage_cases', 'command_id', 'pos_commands');
            $t->enum('resolution', ['lot', 'adjustment'])->nullable();
            $t->string('resolution_reason', 500)->nullable();
            $t->unsignedBigInteger('resolved_cost_cents')->nullable();
            $this->reference($t, 'shortage_cases', 'resolved_by', 'users', true);
            $this->reference($t, 'shortage_cases', 'resolve_command_id', 'pos_commands', true);
            $t->timestamp('created_at');
            $t->timestamp('resolved_at')->nullable();
        });
        Schema::create('stock_counts', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'stock_counts', 'location_id', 'stock_locations');
            $this->reference($t, 'stock_counts', 'product_id', 'products', true);
            $t->enum('state', ['counting', 'submitted', 'approved', 'cancelled'])->default('counting');
            $t->unsignedBigInteger('active_location')->nullable()->storedAs("CASE WHEN state IN ('counting','submitted') THEN location_id ELSE NULL END")->unique();
            $t->unsignedInteger('version')->default(1);
            $t->unsignedInteger('recounts')->default(0);
            $t->timestamp('cutoff_at');
            $this->reference($t, 'stock_counts', 'created_by', 'users');
            foreach (['submitted_by', 'resolved_by'] as $column) {
                $this->reference($t, 'stock_counts', $column, 'users', true);
                $t->timestamp(str_replace('_by', '_at', $column))->nullable();
            }
            $t->string('resolution_reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('stock_count_lines', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'stock_count_lines', 'stock_count_id', 'stock_counts');
            $this->reference($t, 'stock_count_lines', 'product_id', 'products');
            $this->reference($t, 'stock_count_lines', 'lot_id', 'stock_lots');
            $t->decimal('expected', 18, 6);
            $t->decimal('counted', 18, 6)->nullable();
            $t->unique(['stock_count_id', 'lot_id']);
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'stock_movements', 'product_id', 'products');
            $this->reference($t, 'stock_movements', 'location_id', 'stock_locations');
            $this->reference($t, 'stock_movements', 'lot_id', 'stock_lots', true);
            $t->decimal('quantity', 18, 6);
            $t->decimal('unit_cost', 19, 6)->nullable();
            $t->enum('cost_status', ['known', 'provisional']);
            $t->enum('kind', ['receipt', 'opening', 'found', 'transfer_out', 'transfer_in', 'adjustment', 'waste', 'count_adjustment', 'shortage', 'shortage_regularization', 'consumption']);
            $t->string('source_type', 40)->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->string('reason', 500)->nullable();
            $this->reference($t, 'stock_movements', 'actor_id', 'users');
            $this->reference($t, 'stock_movements', 'command_id', 'pos_commands');
            $t->timestamp('created_at');
            $t->index(['establishment_id', 'product_id', 'created_at']);
            $t->index(['source_type', 'source_id']);
        });
        DB::statement('ALTER TABLE purchase_lines ADD CONSTRAINT purchase_line_values CHECK (quantity > 0 AND unit_cost >= 0)');
        DB::statement('ALTER TABLE goods_receipt_lines ADD CONSTRAINT receipt_line_quantity CHECK (quantity >= 0)');
        DB::statement('ALTER TABLE stock_lots ADD CONSTRAINT stock_lot_cost CHECK (unit_cost IS NULL OR unit_cost >= 0)');
        // Only the exception balance (no lot) may be negative: a physical lot never holds less than zero.
        DB::statement('ALTER TABLE stock_balances ADD CONSTRAINT stock_balance_lot_nonnegative CHECK (lot_id IS NOT NULL AND quantity >= 0 OR lot_id IS NULL AND quantity <= 0)');
        DB::statement('ALTER TABLE stock_transfers ADD CONSTRAINT stock_transfer_values CHECK (quantity > 0 AND from_location_id <> to_location_id)');
        DB::statement('ALTER TABLE shortage_cases ADD CONSTRAINT shortage_positive CHECK (quantity > 0)');
        DB::statement('ALTER TABLE stock_count_lines ADD CONSTRAINT count_line_values CHECK (expected >= 0 AND (counted IS NULL OR counted >= 0))');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movement_values CHECK (quantity <> 0 AND (unit_cost IS NULL OR unit_cost >= 0) AND (cost_status = 'provisional' OR unit_cost IS NOT NULL) AND (lot_id IS NOT NULL OR kind IN ('shortage','shortage_regularization','adjustment')))");
    }

    public function down(): void
    {
        foreach (['stock_movements', 'stock_count_lines', 'stock_counts', 'shortage_cases', 'stock_transfers', 'stock_balances', 'goods_receipt_lines', 'stock_lots', 'goods_receipts', 'purchase_lines', 'purchase_orders', 'suppliers', 'stock_locations'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::statement('ALTER TABLE products DROP CHECK product_stock_flags');
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['stock_tracked', 'lot_tracked', 'expiry_required']));
    }

    private function scope(Blueprint $t): void
    {
        $t->id();
        $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
        $t->unique(['id', 'establishment_id']);
    }

    private function reference(Blueprint $t, string $table, string $column, string $target, bool $nullable = false): void
    {
        $definition = $t->unsignedBigInteger($column);
        if ($nullable) {
            $definition->nullable();
        }
        $t->foreign([$column, 'establishment_id'], $table.'_'.$column.'_fk')->references(['id', 'establishment_id'])->on($target)->restrictOnDelete();
    }
};
