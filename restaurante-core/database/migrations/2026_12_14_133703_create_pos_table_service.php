<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_tables', fn (Blueprint $t) => $t->unique(['id', 'establishment_id']));
        Schema::create('service_accounts', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'opened_by', 'users');
            $t->enum('state', ['open', 'closed', 'merged'])->default('open');
            $t->unsignedSmallInteger('guests')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('opened_at');
            $t->unsignedBigInteger('closed_by')->nullable();
            $t->foreign(['closed_by', 'establishment_id'])->references(['id', 'establishment_id'])->on('users')->restrictOnDelete();
            $t->timestamp('closed_at')->nullable();
            $t->unsignedBigInteger('merged_into_id')->nullable();
            $t->foreign(['merged_into_id', 'establishment_id'])->references(['id', 'establishment_id'])->on('service_accounts')->restrictOnDelete();
        });
        Schema::create('service_account_tables', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'service_account_id', 'service_accounts');
            $this->reference($t, 'restaurant_table_id', 'restaurant_tables');
            $this->reference($t, 'assigned_by', 'users');
            $t->timestamp('assigned_at');
            $t->unsignedBigInteger('released_by')->nullable();
            $t->foreign(['released_by', 'establishment_id'])->references(['id', 'establishment_id'])->on('users')->restrictOnDelete();
            $t->timestamp('released_at')->nullable();
            // A table belongs to at most one active service account; occupation is derived from this row.
            $t->unsignedBigInteger('active_table')->nullable()->storedAs('CASE WHEN released_at IS NULL THEN restaurant_table_id ELSE NULL END')->unique();
        });
        Schema::create('service_items', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'service_account_id', 'service_accounts');
            $this->reference($t, 'product_id', 'products');
            $this->reference($t, 'added_by', 'users');
            $t->unsignedBigInteger('origin_item_id')->nullable();
            $t->foreign(['origin_item_id', 'establishment_id'])->references(['id', 'establishment_id'])->on('service_items')->restrictOnDelete();
            $t->string('name', 160);
            $t->string('unit', 2);
            $t->decimal('quantity', 18, 6);
            $t->decimal('unit_price', 19, 6);
            $t->unsignedInteger('price_version');
            $t->unsignedInteger('product_version');
            $t->unsignedBigInteger('total_cents');
            $t->decimal('sold_quantity', 18, 6)->default(0);
            $t->decimal('cancelled_quantity', 18, 6)->default(0);
            $t->decimal('transferred_quantity', 18, 6)->default(0);
            $t->string('note', 300)->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('service_item_cancellations', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'service_item_id', 'service_items');
            $this->reference($t, 'actor_id', 'users');
            $this->reference($t, 'command_id', 'pos_commands');
            $t->decimal('quantity', 18, 6);
            $t->enum('physical_state', ['not_used', 'used']);
            $t->string('destination', 300)->nullable();
            $t->timestamp('created_at');
            $t->unique('command_id');
        });
        Schema::table('sales', function (Blueprint $t) {
            $t->unsignedBigInteger('pos_order_id')->nullable()->change();
            $t->unsignedBigInteger('service_account_id')->nullable()->after('pos_order_id');
            $t->foreign(['service_account_id', 'establishment_id'])->references(['id', 'establishment_id'])->on('service_accounts')->restrictOnDelete();
        });
        Schema::table('sale_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('pos_order_line_id')->nullable()->change();
            $t->unsignedBigInteger('service_item_id')->nullable()->after('pos_order_line_id');
            $t->foreign(['service_item_id', 'establishment_id'])->references(['id', 'establishment_id'])->on('service_items')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE service_items ADD CONSTRAINT service_item_quantity_positive CHECK (quantity > 0),
            ADD CONSTRAINT service_item_resolution_limit CHECK (sold_quantity >= 0 AND cancelled_quantity >= 0 AND transferred_quantity >= 0
                AND sold_quantity + cancelled_quantity + transferred_quantity <= quantity)');
        DB::statement('ALTER TABLE service_item_cancellations ADD CONSTRAINT service_cancellation_positive CHECK (quantity > 0)');
        DB::statement('ALTER TABLE service_accounts ADD CONSTRAINT service_guests_range CHECK (guests IS NULL OR guests BETWEEN 1 AND 500)');
    }

    private function scope(Blueprint $t): void
    {
        $t->id();
        $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
        $t->unique(['id', 'establishment_id']);
    }

    private function reference(Blueprint $t, string $column, string $table): void
    {
        $t->unsignedBigInteger($column);
        // Explicit short names: generated composite names exceed MySQL's 64-character limit here.
        $t->foreign([$column, 'establishment_id'], $t->getTable().'_'.$column.'_fk')->references(['id', 'establishment_id'])->on($table)->restrictOnDelete();
    }

    public function down(): void
    {
        Schema::table('sale_lines', function (Blueprint $t) {
            $t->dropForeign(['service_item_id', 'establishment_id']);
            $t->dropIndex('sale_lines_service_item_id_establishment_id_foreign');
            $t->dropColumn('service_item_id');
        });
        Schema::table('sales', function (Blueprint $t) {
            $t->dropForeign(['service_account_id', 'establishment_id']);
            $t->dropIndex('sales_service_account_id_establishment_id_foreign');
            $t->dropColumn('service_account_id');
        });
        // Counter sale/order references stay nullable on rollback: table sales may already exist without them.
        foreach (['service_item_cancellations', 'service_items', 'service_account_tables', 'service_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('restaurant_tables', fn (Blueprint $t) => $t->dropUnique(['id', 'establishment_id']));
    }
};
