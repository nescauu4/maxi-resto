<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MVL-B: customer orders through the table QR (MVL-02, MVL-03, OP-02, PR-19). The QR carries an opaque random token
 * (only its hash is searchable; the token itself is kept encrypted so the ADM can reprint it). Each phone gets its own
 * session and sees only its own orders. An order waits for a waiter or cashier: only an approved order becomes table
 * items and a kitchen ticket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_tables', function (Blueprint $t) {
            $t->char('qr_token_hash', 64)->nullable()->unique();
            $t->text('qr_token')->nullable();
            $t->timestamp('qr_issued_at')->nullable();
            $t->unsignedBigInteger('qr_issued_by')->nullable();
            $t->foreign(['qr_issued_by', 'establishment_id'], 'restaurant_tables_qr_issuer_fk')->references(['id', 'establishment_id'])->on('users')->restrictOnDelete();
        });
        Schema::create('qr_sessions', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'restaurant_table_id', 'restaurant_tables');
            $this->optional($t, 'service_account_id', 'service_accounts');
            $t->char('token_hash', 64)->unique();
            $t->char('code', 4);
            // First table assignment this session belongs to: releasing it (or any later one) ends an unconfirmed session.
            $t->unsignedBigInteger('since_assignment_id');
            $t->timestamp('created_at');
            $t->timestamp('last_seen_at');
            $t->timestamp('expires_at');
            $t->timestamp('linked_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->enum('closed_reason', ['account_closed', 'table_released', 'expired', 'qr_renewed'])->nullable();
            $t->index(['establishment_id', 'restaurant_table_id', 'closed_at']);
        });
        Schema::create('qr_orders', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'qr_session_id', 'qr_sessions');
            $this->reference($t, 'restaurant_table_id', 'restaurant_tables');
            $this->optional($t, 'service_account_id', 'service_accounts');
            $this->optional($t, 'kitchen_ticket_id', 'kitchen_tickets');
            $t->uuid('command_key');
            $t->enum('state', ['pending', 'review', 'approved', 'rejected', 'withdrawn', 'expired']);
            $t->unsignedBigInteger('total_cents');
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('submitted_at');
            $t->timestamp('review_at')->nullable();
            $this->optional($t, 'decided_by', 'users');
            $t->timestamp('decided_at')->nullable();
            $t->string('reject_reason', 300)->nullable();
            $t->unique(['qr_session_id', 'command_key']);
            $t->index(['establishment_id', 'state']);
        });
        Schema::create('qr_order_lines', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'qr_order_id', 'qr_orders');
            $this->reference($t, 'product_id', 'products');
            $this->optional($t, 'service_item_id', 'service_items');
            $t->string('name', 160);
            $t->string('unit', 2);
            $t->decimal('quantity', 18, 6);
            $t->decimal('unit_price', 19, 6);
            $t->decimal('previous_unit_price', 19, 6)->nullable();
            $t->unsignedInteger('price_version');
            $t->unsignedInteger('product_version');
            $t->unsignedBigInteger('total_cents');
            $t->string('note', 300)->nullable();
        });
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
        $t->foreign([$column, 'establishment_id'], $t->getTable().'_'.$column.'_fk')->references(['id', 'establishment_id'])->on($table)->restrictOnDelete();
    }

    private function optional(Blueprint $t, string $column, string $table): void
    {
        $t->unsignedBigInteger($column)->nullable();
        $t->foreign([$column, 'establishment_id'], $t->getTable().'_'.$column.'_fk')->references(['id', 'establishment_id'])->on($table)->restrictOnDelete();
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_order_lines');
        Schema::dropIfExists('qr_orders');
        Schema::dropIfExists('qr_sessions');
        Schema::table('restaurant_tables', function (Blueprint $t) {
            $t->dropForeign('restaurant_tables_qr_issuer_fk');
            $t->dropIndex('restaurant_tables_qr_issuer_fk');
            $t->dropUnique(['qr_token_hash']);
            $t->dropColumn(['qr_token_hash', 'qr_token', 'qr_issued_at', 'qr_issued_by']);
        });
    }
};
