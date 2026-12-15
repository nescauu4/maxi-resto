<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ERP-C: versioned recipes (ST-03, RN-14), stock issues with a single origin per source and product (RN-10),
 * production orders with parcels (ST-05, PR-06) and the explicit cut-off that switches automatic stock exits on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $t) {
            $t->timestamp('stock_started_at')->nullable();
            $t->unsignedBigInteger('stock_started_by')->nullable();
        });
        Schema::table('products', function (Blueprint $t) {
            $t->unsignedBigInteger('stock_location_id')->nullable();
            $t->foreign(['stock_location_id', 'establishment_id'], 'products_stock_location_fk')->references(['id', 'establishment_id'])->on('stock_locations')->restrictOnDelete();
        });
        Schema::table('kitchen_ticket_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('origin_line_id')->nullable();
            $t->foreign(['origin_line_id', 'establishment_id'], 'kitchen_ticket_lines_origin_fk')->references(['id', 'establishment_id'])->on('kitchen_ticket_lines')->restrictOnDelete();
        });
        Schema::create('recipe_versions', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'recipe_versions', 'product_id', 'products');
            $t->unsignedInteger('number');
            $t->decimal('yield_quantity', 18, 6);
            $t->enum('state', ['draft', 'active', 'retired'])->default('draft');
            $t->unsignedBigInteger('active_product')->nullable()->storedAs("CASE WHEN state = 'active' THEN product_id ELSE NULL END")->unique();
            $t->unsignedInteger('version')->default(1);
            $t->string('notes', 500)->nullable();
            $this->reference($t, 'recipe_versions', 'created_by', 'users');
            $this->reference($t, 'recipe_versions', 'activated_by', 'users', true);
            $t->timestamp('activated_at')->nullable();
            $t->timestamp('retired_at')->nullable();
            $t->timestamps();
            $t->unique(['product_id', 'number']);
        });
        Schema::create('recipe_components', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'recipe_components', 'recipe_version_id', 'recipe_versions');
            $this->reference($t, 'recipe_components', 'product_id', 'products');
            $t->decimal('quantity', 18, 6);
            $t->enum('basis', ['gross', 'net']);
            $t->decimal('loss_rate', 7, 6)->default(0);
            $t->unique(['recipe_version_id', 'product_id']);
        });
        Schema::create('production_orders', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'production_orders', 'product_id', 'products');
            $this->reference($t, 'production_orders', 'recipe_version_id', 'recipe_versions');
            $this->reference($t, 'production_orders', 'location_id', 'stock_locations');
            $t->decimal('planned_quantity', 18, 6);
            $t->enum('state', ['planned', 'in_progress', 'completed', 'cancelled'])->default('planned');
            $t->unsignedInteger('version')->default(1);
            $t->string('notes', 500)->nullable();
            $this->reference($t, 'production_orders', 'created_by', 'users');
            $this->reference($t, 'production_orders', 'closed_by', 'users', true);
            $t->timestamp('closed_at')->nullable();
            $t->string('close_reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('production_batches', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'production_batches', 'production_order_id', 'production_orders');
            $t->unsignedInteger('sequence');
            $t->decimal('quantity', 18, 6);
            $t->enum('state', ['in_progress', 'completed']);
            $t->decimal('good_quantity', 18, 6)->nullable();
            $t->decimal('loss_quantity', 18, 6)->nullable();
            $t->string('loss_reason', 500)->nullable();
            $t->unsignedBigInteger('cost_cents')->default(0);
            $t->boolean('provisional')->default(false);
            $this->reference($t, 'production_batches', 'output_lot_id', 'stock_lots', true);
            $this->reference($t, 'production_batches', 'confirmed_by', 'users');
            $this->reference($t, 'production_batches', 'confirm_command_id', 'pos_commands');
            $t->timestamp('confirmed_at');
            $this->reference($t, 'production_batches', 'completed_by', 'users', true);
            $t->timestamp('completed_at')->nullable();
            $t->unique(['production_order_id', 'sequence']);
        });
        Schema::create('stock_issues', function (Blueprint $t) {
            $this->scope($t);
            $t->enum('source_type', ['kitchen_line', 'service_item', 'pos_order_line', 'production_batch']);
            $t->unsignedBigInteger('source_id');
            $t->enum('purpose', ['ingredient', 'finished']);
            $this->reference($t, 'stock_issues', 'product_id', 'products');
            $this->reference($t, 'stock_issues', 'recipe_version_id', 'recipe_versions', true);
            $this->reference($t, 'stock_issues', 'location_id', 'stock_locations');
            $t->decimal('basis_quantity', 18, 6);
            $t->decimal('quantity', 18, 6);
            $t->decimal('reversed_quantity', 18, 6)->default(0);
            $t->unsignedBigInteger('cost_cents')->default(0);
            $t->boolean('provisional')->default(false);
            $this->reference($t, 'stock_issues', 'command_id', 'pos_commands');
            $t->timestamp('created_at');
            $t->unique(['source_type', 'source_id', 'product_id'], 'stock_issue_origin');
        });
        DB::statement("ALTER TABLE stock_lots MODIFY origin ENUM('receipt','opening','found','production') NOT NULL");
        Schema::table('stock_lots', function (Blueprint $t) {
            $t->unsignedBigInteger('production_batch_id')->nullable();
        });
        DB::statement("ALTER TABLE stock_movements MODIFY kind ENUM('receipt','opening','found','transfer_out','transfer_in','adjustment','waste','count_adjustment','shortage','shortage_regularization','consumption','dispatch','reversal','production_output') NOT NULL");
        DB::statement('ALTER TABLE recipe_versions ADD CONSTRAINT recipe_yield_positive CHECK (yield_quantity > 0)');
        DB::statement("ALTER TABLE recipe_components ADD CONSTRAINT recipe_component_values CHECK (quantity > 0 AND loss_rate >= 0 AND loss_rate < 1 AND (basis = 'net' OR loss_rate = 0))");
        DB::statement('ALTER TABLE production_orders ADD CONSTRAINT production_planned_positive CHECK (planned_quantity > 0)');
        DB::statement("ALTER TABLE production_batches ADD CONSTRAINT production_batch_values CHECK (quantity > 0 AND (state = 'in_progress' OR good_quantity >= 0 AND loss_quantity >= 0 AND good_quantity + loss_quantity = quantity))");
        DB::statement('ALTER TABLE stock_issues ADD CONSTRAINT stock_issue_values CHECK (basis_quantity > 0 AND quantity > 0 AND reversed_quantity >= 0 AND reversed_quantity <= quantity)');
    }

    public function down(): void
    {
        foreach (['stock_issues', 'production_batches', 'production_orders', 'recipe_components', 'recipe_versions'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('stock_lots', fn (Blueprint $t) => $t->dropColumn('production_batch_id'));
        DB::statement("ALTER TABLE stock_lots MODIFY origin ENUM('receipt','opening','found') NOT NULL");
        DB::statement("ALTER TABLE stock_movements MODIFY kind ENUM('receipt','opening','found','transfer_out','transfer_in','adjustment','waste','count_adjustment','shortage','shortage_regularization','consumption') NOT NULL");
        Schema::table('kitchen_ticket_lines', function (Blueprint $t) {
            // Drop the composite index explicitly: dropping only the column would leave it behind on establishment_id.
            $t->dropForeign('kitchen_ticket_lines_origin_fk');
            $t->dropIndex('kitchen_ticket_lines_origin_fk');
            $t->dropColumn('origin_line_id');
        });
        Schema::table('products', function (Blueprint $t) {
            $t->dropForeign('products_stock_location_fk');
            $t->dropIndex('products_stock_location_fk');
            $t->dropColumn('stock_location_id');
        });
        Schema::table('establishments', fn (Blueprint $t) => $t->dropColumn(['stock_started_at', 'stock_started_by']));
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
