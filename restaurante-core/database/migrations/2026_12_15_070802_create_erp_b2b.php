<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ERP-D (PR-10): identified customers with explicit credit, versioned quotations, B2B orders converted once,
 * deposits received at the cash desk as customer credit, allocations to delivery sales and partial deliveries.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) {
            $this->scope($t);
            $t->string('code', 40);
            $t->enum('kind', ['person', 'company']);
            $t->string('name', 160);
            $t->string('contact', 80)->nullable();
            $t->string('tax_id', 40)->nullable();
            $t->string('address', 300)->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedBigInteger('credit_limit_cents')->nullable();
            $t->unsignedSmallInteger('credit_days')->nullable();
            $this->reference($t, 'customers', 'credit_approved_by', 'users', true);
            $t->timestamp('credit_approved_at')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
        });
        Schema::create('quotations', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'quotations', 'customer_id', 'customers');
            $t->unsignedBigInteger('series')->nullable();
            $t->unsignedInteger('revision');
            $t->enum('state', ['draft', 'issued', 'accepted', 'rejected', 'superseded'])->default('draft');
            $t->enum('payment_terms', ['prepaid', 'credit']);
            $t->date('valid_until')->nullable();
            $t->date('expected_at')->nullable();
            $t->string('terms', 500)->nullable();
            $t->unsignedBigInteger('total_cents')->default(0);
            $t->unsignedInteger('version')->default(1);
            $this->reference($t, 'quotations', 'created_by', 'users');
            $this->reference($t, 'quotations', 'issued_by', 'users', true);
            $t->timestamp('issued_at')->nullable();
            $this->reference($t, 'quotations', 'decided_by', 'users', true);
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 300)->nullable();
            $t->timestamps();
            $t->unique(['series', 'revision']);
        });
        Schema::create('quotation_lines', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'quotation_lines', 'quotation_id', 'quotations');
            $this->reference($t, 'quotation_lines', 'product_id', 'products');
            $t->string('name', 160);
            $t->string('unit', 2);
            $t->decimal('quantity', 18, 6);
            $t->decimal('unit_price', 19, 6);
            $t->decimal('catalog_price', 19, 6);
            $t->unsignedBigInteger('total_cents');
            $t->unique(['quotation_id', 'product_id']);
        });
        Schema::create('b2b_orders', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'b2b_orders', 'customer_id', 'customers');
            $this->reference($t, 'b2b_orders', 'quotation_id', 'quotations');
            $t->enum('payment_terms', ['prepaid', 'credit']);
            $t->enum('state', ['confirmed', 'in_progress', 'partially_delivered', 'completed', 'cancelled'])->default('confirmed');
            $t->date('expected_at')->nullable();
            $t->string('terms', 500)->nullable();
            $t->unsignedBigInteger('total_cents');
            $t->unsignedInteger('version')->default(1);
            $this->reference($t, 'b2b_orders', 'created_by', 'users');
            $this->reference($t, 'b2b_orders', 'closed_by', 'users', true);
            $t->timestamp('closed_at')->nullable();
            $t->string('close_reason', 500)->nullable();
            $t->timestamps();
            $t->unique('quotation_id');
        });
        Schema::create('b2b_order_lines', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'b2b_order_lines', 'b2b_order_id', 'b2b_orders');
            $this->reference($t, 'b2b_order_lines', 'product_id', 'products');
            $t->string('name', 160);
            $t->string('unit', 2);
            $t->decimal('quantity', 18, 6);
            $t->decimal('unit_price', 19, 6);
            $t->decimal('delivered_quantity', 18, 6)->default(0);
            $t->decimal('cancelled_quantity', 18, 6)->default(0);
        });
        Schema::create('customer_receipts', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'customer_receipts', 'customer_id', 'customers');
            $this->reference($t, 'customer_receipts', 'b2b_order_id', 'b2b_orders', true);
            $this->reference($t, 'customer_receipts', 'cash_session_id', 'cash_sessions');
            $this->reference($t, 'customer_receipts', 'operator_id', 'users');
            $t->enum('method', ['cash', 'mpesa', 'emola', 'card']);
            $this->reference($t, 'customer_receipts', 'receiving_account_id', 'receiving_accounts', true);
            $t->enum('state', ['pending', 'confirmed']);
            $t->unsignedBigInteger('amount_cents');
            $t->unsignedBigInteger('allocated_cents')->default(0);
            $t->string('external_reference', 100)->nullable();
            $t->string('reference_key', 100)->nullable();
            $t->string('evidence', 300)->nullable();
            $this->reference($t, 'customer_receipts', 'verified_by', 'users', true);
            $t->timestamp('verified_at')->nullable();
            $this->reference($t, 'customer_receipts', 'command_id', 'pos_commands');
            $t->timestamp('created_at');
            $t->unique(['receiving_account_id', 'reference_key'], 'customer_receipt_reference_once');
        });
        Schema::create('receipt_allocations', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'receipt_allocations', 'customer_receipt_id', 'customer_receipts');
            $this->reference($t, 'receipt_allocations', 'sale_id', 'sales');
            $t->unsignedBigInteger('amount_cents');
            $this->reference($t, 'receipt_allocations', 'command_id', 'pos_commands');
            $t->timestamp('created_at');
        });
        Schema::create('b2b_deliveries', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'b2b_deliveries', 'b2b_order_id', 'b2b_orders');
            $this->reference($t, 'b2b_deliveries', 'sale_id', 'sales');
            $t->enum('state', ['awaiting_payment', 'dispatched']);
            $t->string('received_by', 120)->nullable();
            $this->reference($t, 'b2b_deliveries', 'created_by', 'users');
            $this->reference($t, 'b2b_deliveries', 'dispatched_by', 'users', true);
            $t->timestamp('created_at');
            $t->timestamp('dispatched_at')->nullable();
            $t->unique('sale_id');
        });
        Schema::table('sales', function (Blueprint $t) {
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('b2b_order_id')->nullable();
            $t->date('credit_due_at')->nullable();
            $t->foreign(['customer_id', 'establishment_id'], 'sales_customer_fk')->references(['id', 'establishment_id'])->on('customers')->restrictOnDelete();
            $t->foreign(['b2b_order_id', 'establishment_id'], 'sales_b2b_order_fk')->references(['id', 'establishment_id'])->on('b2b_orders')->restrictOnDelete();
        });
        Schema::table('sale_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('b2b_order_line_id')->nullable();
            $t->foreign(['b2b_order_line_id', 'establishment_id'], 'sale_lines_b2b_line_fk')->references(['id', 'establishment_id'])->on('b2b_order_lines')->restrictOnDelete();
        });
        Schema::table('production_orders', function (Blueprint $t) {
            $t->unsignedBigInteger('b2b_order_line_id')->nullable();
            $t->foreign(['b2b_order_line_id', 'establishment_id'], 'production_orders_b2b_line_fk')->references(['id', 'establishment_id'])->on('b2b_order_lines')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE stock_issues MODIFY source_type ENUM('kitchen_line','service_item','pos_order_line','production_batch','sale_line') NOT NULL");
        DB::statement("ALTER TABLE cash_movements MODIFY kind ENUM('opening','payment','supply','withdrawal','refund','transfer_out','transfer_in','transfer_return','customer_receipt') NOT NULL");
        DB::statement('ALTER TABLE customers ADD CONSTRAINT customer_credit_terms CHECK ((credit_limit_cents IS NULL) = (credit_days IS NULL) AND (credit_limit_cents IS NULL) = (credit_approved_by IS NULL))');
        DB::statement('ALTER TABLE quotation_lines ADD CONSTRAINT quotation_line_positive CHECK (quantity > 0)');
        DB::statement('ALTER TABLE b2b_order_lines ADD CONSTRAINT b2b_line_quantities CHECK (quantity > 0 AND delivered_quantity >= 0 AND cancelled_quantity >= 0 AND delivered_quantity + cancelled_quantity <= quantity)');
        DB::statement('ALTER TABLE customer_receipts ADD CONSTRAINT customer_receipt_amounts CHECK (amount_cents > 0 AND allocated_cents <= amount_cents AND (state = \'confirmed\' OR allocated_cents = 0))');
        DB::statement('ALTER TABLE receipt_allocations ADD CONSTRAINT receipt_allocation_positive CHECK (amount_cents > 0)');
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE cash_movements MODIFY kind ENUM('opening','payment','supply','withdrawal','refund','transfer_out','transfer_in','transfer_return') NOT NULL");
        DB::statement("ALTER TABLE stock_issues MODIFY source_type ENUM('kitchen_line','service_item','pos_order_line','production_batch') NOT NULL");
        foreach ([['production_orders', 'production_orders_b2b_line_fk', ['b2b_order_line_id']], ['sale_lines', 'sale_lines_b2b_line_fk', ['b2b_order_line_id']]] as [$table, $fk, $columns]) {
            Schema::table($table, function (Blueprint $t) use ($fk, $columns) {
                $t->dropForeign($fk);
                $t->dropIndex($fk);
                $t->dropColumn($columns);
            });
        }
        Schema::table('sales', function (Blueprint $t) {
            $t->dropForeign('sales_customer_fk');
            $t->dropIndex('sales_customer_fk');
            $t->dropForeign('sales_b2b_order_fk');
            $t->dropIndex('sales_b2b_order_fk');
            $t->dropColumn(['customer_id', 'b2b_order_id', 'credit_due_at']);
        });
        foreach (['b2b_deliveries', 'receipt_allocations', 'customer_receipts', 'b2b_order_lines', 'b2b_orders', 'quotation_lines', 'quotations', 'customers'] as $table) {
            Schema::dropIfExists($table);
        }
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
