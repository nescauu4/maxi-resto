<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-026: invoices and credit notes numbered by the system, the restaurant's fiscal data, IVA rates kept as settings,
 * and the instant the restaurant left the rehearsal. Issued documents are snapshots: corrections are new documents.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Null while rehearsing: documents then use a separate «ENSAIO» series and carry the mark.
        Schema::table('establishments', fn (Blueprint $t) => $t->timestamp('live_at')->nullable());

        Schema::create('tax_rates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->string('name', 60);
            $t->unsignedSmallInteger('rate_bp');
            $t->string('note', 200)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['id', 'establishment_id']);
            $t->unique(['establishment_id', 'name']);
        });

        Schema::create('invoice_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->unique()->constrained()->restrictOnDelete();
            $t->char('nuit', 9);
            $t->boolean('charges_vat');
            $t->string('vat_note', 200)->nullable();
            $this->reference($t, 'default_tax_rate_id', 'tax_rates', 'invoice_settings_rate_fk', true);
            $t->string('authorization', 160)->nullable();
            $t->boolean('enabled')->default(false);
            $t->timestamp('enabled_at')->nullable();
            $t->unsignedInteger('version')->default(1);
            $this->reference($t, 'updated_by', 'users', 'invoice_settings_user_fk');
            $t->timestamps();
        });

        Schema::table('products', fn (Blueprint $t) => $this->reference($t, 'tax_rate_id', 'tax_rates', 'products_tax_rate_fk', true));
        Schema::table('sales', function (Blueprint $t) {
            $t->string('invoice_name', 160)->nullable();
            $t->char('invoice_nuit', 9)->nullable();
            $t->string('invoice_address', 300)->nullable();
        });

        Schema::create('invoice_series', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->enum('kind', ['invoice', 'credit_note']);
            $t->boolean('live');
            $t->unsignedSmallInteger('year');
            $t->unsignedInteger('last_number')->default(0);
            $t->timestamp('last_issued_at')->nullable();
            $t->unique(['establishment_id', 'kind', 'live', 'year']);
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->enum('kind', ['invoice', 'credit_note']);
            $t->boolean('live');
            $t->unsignedSmallInteger('year');
            $t->unsignedInteger('number');
            $t->string('reference', 40);
            $this->reference($t, 'sale_id', 'sales', 'invoices_sale_fk');
            $this->reference($t, 'sale_adjustment_id', 'sale_adjustments', 'invoices_adjustment_fk', true);
            $t->unique('sale_adjustment_id');
            $t->unsignedBigInteger('credited_invoice_id')->nullable();
            $t->string('issuer_name', 160);
            $t->string('issuer_trade_name', 160)->nullable();
            $t->char('issuer_nuit', 9);
            $t->string('issuer_address', 255);
            $t->string('issuer_contact', 120)->nullable();
            $t->string('authorization', 160)->nullable();
            $t->string('customer_name', 160)->nullable();
            $t->char('customer_nuit', 9)->nullable();
            $t->string('customer_address', 300)->nullable();
            foreach (['net_cents', 'tax_cents', 'total_cents', 'paid_cents'] as $amount) {
                $t->unsignedBigInteger($amount);
            }
            $t->json('taxes');
            $t->json('payments');
            $t->date('due_on')->nullable();
            $t->string('reason', 500)->nullable();
            $this->reference($t, 'operator_id', 'users', 'invoices_operator_fk');
            $this->reference($t, 'device_id', 'devices', 'invoices_device_fk');
            $this->reference($t, 'command_id', 'pos_commands', 'invoices_command_fk');
            $t->timestamp('issued_at');
            $t->unique(['id', 'establishment_id']);
            $t->unique(['establishment_id', 'kind', 'live', 'year', 'number'], 'invoices_number_unique');
            $t->unique(['establishment_id', 'reference']);
            $t->index(['establishment_id', 'issued_at']);
        });
        Schema::table('invoices', fn (Blueprint $t) => $t->foreign(['credited_invoice_id', 'establishment_id'], 'invoices_credited_fk')
            ->references(['id', 'establishment_id'])->on('invoices')->restrictOnDelete());
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_totals CHECK (total_cents = net_cents + tax_cents AND total_cents > 0), ADD CONSTRAINT invoices_credit CHECK ((kind = 'credit_note') = (credited_invoice_id IS NOT NULL))");

        Schema::create('invoice_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $this->reference($t, 'invoice_id', 'invoices', 'invoice_lines_invoice_fk');
            $this->reference($t, 'sale_line_id', 'sale_lines', 'invoice_lines_sale_line_fk');
            $t->foreignId('credited_line_id')->nullable()->constrained('invoice_lines')->restrictOnDelete();
            $t->unsignedSmallInteger('position');
            $t->string('name', 160);
            $t->string('unit', 20);
            $t->decimal('quantity', 18, 6);
            $t->decimal('unit_price', 19, 6);
            foreach (['discount_cents', 'net_cents', 'tax_cents', 'total_cents'] as $amount) {
                $t->unsignedBigInteger($amount);
            }
            $t->string('tax_name', 60);
            $t->unsignedSmallInteger('rate_bp');
            $t->string('tax_note', 200)->nullable();
            $t->unique(['invoice_id', 'position']);
        });
        DB::statement('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_totals CHECK (total_cents = net_cents + tax_cents)');

        // Invoices are printed copies like receipts; «drawer» is the pulse that opens the cash drawer through the printer.
        Schema::table('print_jobs', fn (Blueprint $t) => $t->enum('document_type', ['sale_receipt', 'kitchen_ticket', 'printer_test', 'invoice', 'drawer'])->change());
        Schema::table('printer_settings', fn (Blueprint $t) => $t->unsignedTinyInteger('drawer_pin')->nullable()->after('kitchen_auto'));
    }

    public function down(): void
    {
        DB::table('print_jobs')->whereIn('document_type', ['invoice', 'drawer'])->delete();
        Schema::table('print_jobs', fn (Blueprint $t) => $t->enum('document_type', ['sale_receipt', 'kitchen_ticket', 'printer_test'])->change());
        Schema::table('printer_settings', fn (Blueprint $t) => $t->dropColumn('drawer_pin'));
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_series');
        Schema::table('sales', fn (Blueprint $t) => $t->dropColumn(['invoice_name', 'invoice_nuit', 'invoice_address']));
        Schema::table('products', function (Blueprint $t) {
            $t->dropForeign('products_tax_rate_fk');
            $t->dropColumn('tax_rate_id');
        });
        Schema::dropIfExists('invoice_settings');
        Schema::dropIfExists('tax_rates');
        Schema::table('establishments', fn (Blueprint $t) => $t->dropColumn('live_at'));
    }

    private function reference(Blueprint $t, string $column, string $table, string $name, bool $nullable = false): void
    {
        $t->unsignedBigInteger($column)->nullable($nullable);
        $t->foreign([$column, 'establishment_id'], $name)->references(['id', 'establishment_id'])->on($table)->restrictOnDelete();
    }
};
