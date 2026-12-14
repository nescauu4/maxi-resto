<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'devices'] as $name) {
            Schema::table($name, fn (Blueprint $t) => $t->unique(['id', 'establishment_id']));
        }
        Schema::table('products', function (Blueprint $t) {
            $t->boolean('pos_enabled')->default(false);
            $t->unsignedInteger('version')->default(1);
        });
        Schema::create('pos_commands', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'actor_id', 'users');
            $t->uuid('command_key');
            $t->string('name', 60);
            $t->char('payload_hash', 64);
            $t->json('result')->nullable();
            $t->timestamp('created_at');
            $t->unique(['establishment_id', 'actor_id', 'command_key'], 'pos_command_intention');
        });
        Schema::create('pos_approvals', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'command_id', 'pos_commands');
            $this->reference($t, 'requester_id', 'users');
            $this->reference($t, 'approver_id', 'users');
            $t->string('operation', 60);
            $t->json('snapshot');
            $t->string('reason', 500);
            $t->boolean('self_approved');
            $t->timestamp('consumed_at');
            $t->unique('command_id');
        });
        Schema::create('cash_sessions', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'device_id', 'devices');
            $this->reference($t, 'operator_id', 'users');
            $t->enum('state', ['open', 'counting', 'closed'])->default('open');
            $t->unsignedBigInteger('active_device')->nullable()->storedAs("CASE WHEN state <> 'closed' THEN device_id ELSE NULL END")->unique();
            $t->unsignedBigInteger('active_operator')->nullable()->storedAs("CASE WHEN state <> 'closed' THEN operator_id ELSE NULL END")->unique();
            $t->unsignedInteger('version')->default(1);
            $t->unsignedBigInteger('opening_cents');
            $t->unsignedBigInteger('counted_cents')->nullable();
            $t->bigInteger('expected_cents')->nullable();
            $t->bigInteger('difference_cents')->nullable();
            $t->json('closing_snapshot')->nullable();
            $t->timestamp('opened_at');
            $t->timestamp('closed_at')->nullable();
        });
        Schema::create('pos_orders', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'cash_session_id', 'cash_sessions');
            $this->reference($t, 'operator_id', 'users');
            $t->enum('state', ['draft', 'confirmed'])->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });
        Schema::create('pos_order_lines', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'pos_order_id', 'pos_orders');
            $this->reference($t, 'product_id', 'products');
            $t->string('name', 160);
            $t->string('unit', 2);
            $t->decimal('quantity', 18, 6);
            $t->decimal('unit_price', 19, 6);
            $t->unsignedInteger('price_version');
            $t->unsignedInteger('product_version');
            $t->unsignedBigInteger('total_cents');
            $t->string('note', 300)->nullable();
        });
        Schema::create('sales', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'pos_order_id', 'pos_orders');
            $this->reference($t, 'cash_session_id', 'cash_sessions');
            $this->reference($t, 'operator_id', 'users');
            $t->unsignedBigInteger('total_cents');
            $t->unsignedBigInteger('paid_cents')->default(0);
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('confirmed_at');
            $t->unique('pos_order_id');
        });
        Schema::create('sale_lines', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'sale_id', 'sales');
            $this->reference($t, 'pos_order_line_id', 'pos_order_lines');
            $this->reference($t, 'product_id', 'products');
            $t->string('name', 160);
            $t->string('unit', 2);
            $t->decimal('quantity', 18, 6);
            $t->decimal('unit_price', 19, 6);
            $t->unsignedInteger('price_version');
            $t->unsignedBigInteger('total_cents');
            $t->unique('pos_order_line_id');
        });
        Schema::create('receiving_accounts', function (Blueprint $t) {
            $this->scope($t);
            $t->enum('method', ['mpesa', 'emola', 'card']);
            $t->string('code', 40);
            $t->string('name', 120);
            $t->boolean('active')->default(true);
            $t->unique(['establishment_id', 'code']);
        });
        Schema::create('payment_attempts', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'sale_id', 'sales');
            $this->reference($t, 'cash_session_id', 'cash_sessions');
            $this->reference($t, 'operator_id', 'users');
            $t->unsignedBigInteger('receiving_account_id')->nullable();
            $t->foreign(['receiving_account_id', 'establishment_id'])->references(['id', 'establishment_id'])->on('receiving_accounts')->restrictOnDelete();
            $t->enum('method', ['cash', 'mpesa', 'emola', 'card']);
            $t->enum('state', ['pending', 'confirmed', 'divergent']);
            $t->unsignedBigInteger('amount_cents');
            $t->unsignedBigInteger('tendered_cents')->nullable();
            $t->unsignedBigInteger('change_cents')->nullable();
            $t->string('external_reference', 100)->nullable();
            $t->string('reference_key', 100)->nullable();
            $t->string('evidence', 300)->nullable();
            $t->unsignedBigInteger('verified_by')->nullable();
            $t->foreign('verified_by')->references('id')->on('users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->timestamp('verified_at')->nullable();
            $t->unique(['receiving_account_id', 'reference_key'], 'payment_reference_once');
        });
        Schema::create('cash_movements', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'cash_session_id', 'cash_sessions');
            $this->reference($t, 'actor_id', 'users');
            $this->reference($t, 'command_id', 'pos_commands');
            $t->enum('kind', ['opening', 'payment', 'supply', 'withdrawal']);
            $t->bigInteger('amount_cents');
            $t->string('reason', 500);
            $t->timestamp('created_at');
            $t->unique('command_id');
        });
        DB::statement('ALTER TABLE sales ADD CONSTRAINT sale_paid_limit CHECK (paid_cents <= total_cents)');
        DB::statement('ALTER TABLE pos_order_lines ADD CONSTRAINT order_quantity_positive CHECK (quantity > 0)');
        DB::statement('ALTER TABLE sale_lines ADD CONSTRAINT sale_quantity_positive CHECK (quantity > 0)');
        DB::statement('ALTER TABLE payment_attempts ADD CONSTRAINT payment_positive CHECK (amount_cents > 0)');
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
        $t->foreign([$column, 'establishment_id'])->references(['id', 'establishment_id'])->on($table)->restrictOnDelete();
    }

    public function down(): void
    {
        foreach (['cash_movements', 'payment_attempts', 'receiving_accounts', 'sale_lines', 'sales', 'pos_order_lines', 'pos_orders', 'cash_sessions', 'pos_approvals', 'pos_commands'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['pos_enabled', 'version']));
        foreach (['users', 'devices'] as $name) {
            Schema::table($name, fn (Blueprint $t) => $t->dropUnique(['id', 'establishment_id']));
        }
    }
};
