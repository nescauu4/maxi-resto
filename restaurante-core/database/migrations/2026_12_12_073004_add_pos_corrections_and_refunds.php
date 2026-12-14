<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_orders', function (Blueprint $t) {
            $t->unsignedBigInteger('discount_cents')->default(0);
            $t->unsignedBigInteger('discount_command_id')->nullable();
            $t->foreign('discount_command_id')->references('id')->on('pos_commands')->restrictOnDelete();
        });
        Schema::table('sales', function (Blueprint $t) {
            $t->unsignedBigInteger('discount_cents')->default(0);
            $t->unsignedBigInteger('adjusted_cents')->default(0);
            $t->unsignedBigInteger('refunded_cents')->default(0);
        });
        Schema::table('sale_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('gross_cents')->default(0);
            $t->unsignedBigInteger('discount_cents')->default(0);
        });
        DB::table('sale_lines')->update(['gross_cents' => DB::raw('total_cents')]);
        Schema::table('payment_attempts', fn (Blueprint $t) => $t->unsignedBigInteger('refunded_cents')->default(0));
        DB::statement("ALTER TABLE payment_attempts MODIFY state ENUM('pending','confirmed','divergent','rejected') NOT NULL");
        DB::statement("ALTER TABLE cash_movements MODIFY kind ENUM('opening','payment','supply','withdrawal','refund') NOT NULL");
        Schema::create('sale_adjustments', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'sale_id', 'sales');
            $this->reference($t, 'actor_id', 'users');
            $this->reference($t, 'command_id', 'pos_commands');
            $t->enum('kind', ['return', 'cancel']);
            $t->unsignedBigInteger('amount_cents');
            $t->string('reason', 500);
            $t->timestamp('created_at');
            $t->unique('command_id');
        });
        Schema::create('sale_adjustment_lines', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'adjustment_id', 'sale_adjustments');
            $this->reference($t, 'sale_line_id', 'sale_lines');
            $t->decimal('quantity', 18, 6);
            $t->unsignedBigInteger('amount_cents');
            $t->enum('physical_state', ['not_used', 'used']);
            $t->string('destination', 300)->nullable();
            $t->unique(['adjustment_id', 'sale_line_id']);
        });
        Schema::create('payment_refunds', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'payment_id', 'payment_attempts');
            $this->reference($t, 'sale_id', 'sales');
            $this->reference($t, 'cash_session_id', 'cash_sessions');
            $this->reference($t, 'actor_id', 'users');
            $this->reference($t, 'command_id', 'pos_commands');
            $this->reference($t, 'approval_command_id', 'pos_commands');
            $t->unsignedBigInteger('receiving_account_id')->nullable();
            $t->foreign(['receiving_account_id', 'establishment_id'])->references(['id', 'establishment_id'])->on('receiving_accounts')->restrictOnDelete();
            $t->enum('method', ['cash', 'mpesa', 'emola', 'card']);
            $t->enum('state', ['pending', 'confirmed', 'voided']);
            $t->unsignedBigInteger('amount_cents');
            $t->boolean('allocated');
            $t->string('reason', 500);
            $t->string('external_reference', 100)->nullable();
            $t->string('reference_key', 100)->nullable();
            $t->string('evidence', 300)->nullable();
            $t->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('verification_session_id')->nullable()->constrained('cash_sessions')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->timestamp('confirmed_at')->nullable();
            $t->unique('command_id');
            $t->unique(['receiving_account_id', 'reference_key'], 'refund_reference_once');
        });
        DB::statement('ALTER TABLE sales ADD CONSTRAINT sale_adjustment_limit CHECK (adjusted_cents <= total_cents), ADD CONSTRAINT sale_refund_limit CHECK (refunded_cents <= paid_cents)');
        DB::statement('ALTER TABLE sale_lines ADD CONSTRAINT line_discount_limit CHECK (discount_cents <= gross_cents AND total_cents = gross_cents - discount_cents)');
        DB::statement('ALTER TABLE payment_attempts ADD CONSTRAINT payment_refund_limit CHECK (refunded_cents <= amount_cents)');
        DB::statement('ALTER TABLE payment_refunds ADD CONSTRAINT refund_positive CHECK (amount_cents > 0)');
        DB::statement('ALTER TABLE sale_adjustment_lines ADD CONSTRAINT adjustment_quantity_positive CHECK (quantity > 0)');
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
        foreach (['payment_refunds', 'sale_adjustment_lines', 'sale_adjustments'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::statement('ALTER TABLE sales DROP CHECK sale_adjustment_limit, DROP CHECK sale_refund_limit');
        DB::statement('ALTER TABLE sale_lines DROP CHECK line_discount_limit');
        DB::statement('ALTER TABLE payment_attempts DROP CHECK payment_refund_limit');
        Schema::table('payment_attempts', fn (Blueprint $t) => $t->dropColumn('refunded_cents'));
        Schema::table('sale_lines', fn (Blueprint $t) => $t->dropColumn(['gross_cents', 'discount_cents']));
        Schema::table('sales', fn (Blueprint $t) => $t->dropColumn(['discount_cents', 'adjusted_cents', 'refunded_cents']));
        Schema::table('pos_orders', function (Blueprint $t) {
            $t->dropForeign(['discount_command_id']);
            $t->dropColumn(['discount_cents', 'discount_command_id']);
        });
        // Extended enum values are retained on rollback to avoid rewriting historical financial events.
    }
};
