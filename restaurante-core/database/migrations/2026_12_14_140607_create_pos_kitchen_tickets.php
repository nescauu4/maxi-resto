<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POS-G: kitchen tickets (one per «Enviar para a cozinha») and their lines. Ingredient consumption
 * is not posted yet: stock arrives with ERP-B/C.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_items', fn (Blueprint $t) => $t->decimal('sent_quantity', 18, 6)->default(0)->after('transferred_quantity'));
        Schema::create('kitchen_tickets', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'service_account_id', 'service_accounts');
            $t->unsignedInteger('number');
            $t->string('label', 200);
            $t->enum('state', ['pending', 'preparing', 'ready', 'delivered', 'cancelled'])->default('pending');
            $t->unsignedInteger('version')->default(1);
            $this->reference($t, 'sent_by', 'users');
            $this->reference($t, 'command_id', 'pos_commands');
            $t->timestamp('sent_at');
            foreach (['started', 'ready', 'delivered', 'cancelled'] as $step) {
                $this->optional($t, $step.'_by', 'users');
                $t->timestamp($step.'_at')->nullable();
            }
            $this->optional($t, 'started_device_id', 'devices');
            $this->optional($t, 'ready_device_id', 'devices');
            $t->unique(['establishment_id', 'number']);
            $t->unique('command_id');
            $t->index(['establishment_id', 'state']);
        });
        Schema::create('kitchen_ticket_lines', function (Blueprint $t) {
            $this->scope($t);
            $this->reference($t, 'kitchen_ticket_id', 'kitchen_tickets');
            $this->reference($t, 'service_item_id', 'service_items');
            $t->string('name', 160);
            $t->string('unit', 2);
            $t->decimal('quantity', 18, 6);
            $t->decimal('cancelled_quantity', 18, 6)->default(0);
            $t->decimal('transferred_quantity', 18, 6)->default(0);
            $t->string('note', 300)->nullable();
            $t->string('transfer_note', 300)->nullable();
        });
        Schema::table('service_item_cancellations', fn (Blueprint $t) => $t->decimal('sent_quantity', 18, 6)->default(0)->after('quantity'));
        DB::statement('ALTER TABLE service_items ADD CONSTRAINT service_item_sent_limit CHECK (sent_quantity >= 0
            AND sent_quantity + cancelled_quantity + transferred_quantity <= quantity)');
        DB::statement('ALTER TABLE kitchen_ticket_lines ADD CONSTRAINT kitchen_line_quantity CHECK (quantity > 0
            AND cancelled_quantity >= 0 AND transferred_quantity >= 0 AND cancelled_quantity + transferred_quantity <= quantity)');
        DB::statement('ALTER TABLE service_item_cancellations ADD CONSTRAINT service_cancellation_sent CHECK (sent_quantity >= 0 AND sent_quantity <= quantity)');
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
        DB::statement('ALTER TABLE service_item_cancellations DROP CHECK service_cancellation_sent');
        DB::statement('ALTER TABLE service_items DROP CHECK service_item_sent_limit');
        Schema::table('service_item_cancellations', fn (Blueprint $t) => $t->dropColumn('sent_quantity'));
        Schema::dropIfExists('kitchen_ticket_lines');
        Schema::dropIfExists('kitchen_tickets');
        Schema::table('service_items', fn (Blueprint $t) => $t->dropColumn('sent_quantity'));
    }
};
