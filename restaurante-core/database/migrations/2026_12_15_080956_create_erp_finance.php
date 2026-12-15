<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ERP-E (PR-11): operational finance. Obligations (approved expenses and supplier invoices of received purchases)
 * with partial payments, cash payments through an open cash session, refunds of unallocated customer credit and
 * digital reconciliation lines that link external evidence to receipts that already exist (never create another).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_obligations', function (Blueprint $t) {
            $this->scope($t);
            $t->enum('kind', ['expense', 'supplier']);
            $t->string('category', 30);
            $t->string('description', 300);
            $t->string('beneficiary', 160);
            $this->reference($t, 'finance_obligations', 'supplier_id', 'suppliers', true);
            $this->reference($t, 'finance_obligations', 'purchase_order_id', 'purchase_orders', true);
            $t->string('document_reference', 80)->nullable();
            $t->string('document_key', 80)->nullable();
            $t->string('evidence', 300)->nullable();
            $t->unsignedBigInteger('amount_cents');
            $t->unsignedBigInteger('paid_cents')->default(0);
            $t->date('due_at')->nullable();
            $t->enum('state', ['requested', 'approved', 'paid', 'rejected', 'cancelled'])->default('requested');
            $this->reference($t, 'finance_obligations', 'created_by', 'users');
            $this->reference($t, 'finance_obligations', 'decided_by', 'users', true);
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            // A purchase gives one supplier obligation; a supplier document is registered once.
            $t->unique('purchase_order_id', 'obligation_purchase_once');
            $t->unique(['establishment_id', 'supplier_id', 'document_key'], 'obligation_document_once');
            $t->index(['establishment_id', 'state', 'due_at']);
        });
        Schema::create('obligation_payments', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'obligation_payments', 'obligation_id', 'finance_obligations');
            $t->enum('method', ['cash', 'transfer', 'mpesa', 'emola', 'card', 'cheque']);
            $t->enum('state', ['confirmed', 'voided'])->default('confirmed');
            $t->unsignedBigInteger('amount_cents');
            $t->date('paid_at');
            $this->reference($t, 'obligation_payments', 'cash_session_id', 'cash_sessions', true);
            $t->string('paid_from', 80)->nullable();
            $t->string('external_reference', 100)->nullable();
            $t->string('reference_key', 100)->nullable();
            $this->reference($t, 'obligation_payments', 'actor_id', 'users');
            $this->reference($t, 'obligation_payments', 'command_id', 'pos_commands');
            $this->reference($t, 'obligation_payments', 'voided_by', 'users', true);
            $t->timestamp('voided_at')->nullable();
            $this->reference($t, 'obligation_payments', 'void_command_id', 'pos_commands', true);
            $t->timestamp('created_at');
            $t->unique('command_id');
            $t->unique(['establishment_id', 'method', 'reference_key'], 'obligation_payment_reference_once');
        });
        Schema::table('customer_receipts', function (Blueprint $t) {
            $t->unsignedBigInteger('refunded_cents')->default(0)->after('allocated_cents');
        });
        Schema::create('customer_refunds', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'customer_refunds', 'customer_receipt_id', 'customer_receipts');
            $this->reference($t, 'customer_refunds', 'customer_id', 'customers');
            $this->reference($t, 'customer_refunds', 'cash_session_id', 'cash_sessions');
            $this->reference($t, 'customer_refunds', 'actor_id', 'users');
            $this->reference($t, 'customer_refunds', 'command_id', 'pos_commands');
            $t->enum('method', ['cash', 'mpesa', 'emola', 'card']);
            $t->unsignedBigInteger('amount_cents');
            $this->reference($t, 'customer_refunds', 'receiving_account_id', 'receiving_accounts', true);
            $t->string('external_reference', 100)->nullable();
            $t->string('reference_key', 100)->nullable();
            $t->timestamp('created_at');
            $t->unique('command_id');
            $t->unique(['receiving_account_id', 'reference_key'], 'customer_refund_reference_once');
        });
        Schema::create('reconciliation_lines', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'reconciliation_lines', 'receiving_account_id', 'receiving_accounts');
            $t->string('external_reference', 100);
            $t->string('reference_key', 100);
            $t->date('observed_on');
            $t->unsignedBigInteger('amount_cents');
            $t->enum('match_type', ['payment', 'customer_receipt'])->nullable();
            $t->unsignedBigInteger('match_id')->nullable();
            $t->unsignedBigInteger('expected_cents')->nullable();
            $t->enum('status', ['matched', 'divergent', 'unmatched', 'resolved']);
            $t->string('resolution_note', 500)->nullable();
            $this->reference($t, 'reconciliation_lines', 'resolved_by', 'users', true);
            $t->timestamp('resolved_at')->nullable();
            $this->reference($t, 'reconciliation_lines', 'created_by', 'users');
            $this->reference($t, 'reconciliation_lines', 'command_id', 'pos_commands');
            $t->timestamp('created_at');
            // Each external reference of an account is reconciled once (ERP-09: duplicate reference is a case, not a second receipt).
            $t->unique(['receiving_account_id', 'reference_key'], 'reconciliation_reference_once');
            $t->unique(['match_type', 'match_id'], 'reconciliation_match_once');
        });
        DB::statement("ALTER TABLE cash_movements MODIFY kind ENUM('opening','payment','supply','withdrawal','refund','transfer_out','transfer_in','transfer_return','customer_receipt','customer_refund','expense_payment','expense_payment_void') NOT NULL");
        DB::statement('ALTER TABLE finance_obligations ADD CONSTRAINT obligation_amounts CHECK (amount_cents > 0 AND paid_cents <= amount_cents AND (state = \'paid\') = (paid_cents = amount_cents))');
        DB::statement('ALTER TABLE obligation_payments ADD CONSTRAINT obligation_payment_positive CHECK (amount_cents > 0 AND (method = \'cash\') = (cash_session_id IS NOT NULL))');
        DB::statement('ALTER TABLE customer_receipts DROP CHECK customer_receipt_amounts');
        DB::statement('ALTER TABLE customer_receipts ADD CONSTRAINT customer_receipt_amounts CHECK (amount_cents > 0 AND allocated_cents + refunded_cents <= amount_cents AND (state = \'confirmed\' OR (allocated_cents = 0 AND refunded_cents = 0)))');
        DB::statement('ALTER TABLE customer_refunds ADD CONSTRAINT customer_refund_positive CHECK (amount_cents > 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE customer_receipts DROP CHECK customer_receipt_amounts');
        DB::statement('ALTER TABLE customer_receipts ADD CONSTRAINT customer_receipt_amounts CHECK (amount_cents > 0 AND allocated_cents <= amount_cents AND (state = \'confirmed\' OR allocated_cents = 0))');
        DB::statement("ALTER TABLE cash_movements MODIFY kind ENUM('opening','payment','supply','withdrawal','refund','transfer_out','transfer_in','transfer_return','customer_receipt') NOT NULL");
        foreach (['reconciliation_lines', 'customer_refunds', 'obligation_payments', 'finance_obligations'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('customer_receipts', function (Blueprint $t) {
            $t->dropColumn('refunded_cents');
        });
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
