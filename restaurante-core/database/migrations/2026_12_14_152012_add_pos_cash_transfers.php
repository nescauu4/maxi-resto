<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POS-05: cash transfer between registers in two legs with one reference. The source leg leaves when
 * requested (manager approval); the destination accepts it into its session or refuses and the cash returns.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE cash_movements MODIFY kind ENUM('opening','payment','supply','withdrawal','refund','transfer_out','transfer_in','transfer_return') NOT NULL");
        Schema::create('cash_transfers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->unique(['id', 'establishment_id']);
            foreach (['source_session_id' => 'cash_sessions', 'target_session_id' => 'cash_sessions', 'requested_by' => 'users', 'request_command_id' => 'pos_commands'] as $column => $table) {
                $t->unsignedBigInteger($column);
                $t->foreign([$column, 'establishment_id'], 'cash_transfers_'.$column.'_fk')->references(['id', 'establishment_id'])->on($table)->restrictOnDelete();
            }
            $t->unsignedBigInteger('amount_cents');
            $t->string('reason', 500);
            $t->enum('state', ['pending', 'accepted', 'rejected'])->default('pending');
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('requested_at');
            foreach (['resolved_by' => 'users', 'resolve_command_id' => 'pos_commands'] as $column => $table) {
                $t->unsignedBigInteger($column)->nullable();
                $t->foreign([$column, 'establishment_id'], 'cash_transfers_'.$column.'_fk')->references(['id', 'establishment_id'])->on($table)->restrictOnDelete();
            }
            $t->timestamp('resolved_at')->nullable();
            $t->string('resolution_note', 300)->nullable();
            $t->unique('request_command_id');
        });
        DB::statement('ALTER TABLE cash_transfers ADD CONSTRAINT cash_transfer_positive CHECK (amount_cents > 0 AND source_session_id <> target_session_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_transfers');
        // Fails while transfer movements exist; keep the migration in that case.
        DB::statement("ALTER TABLE cash_movements MODIFY kind ENUM('opening','payment','supply','withdrawal','refund') NOT NULL");
    }
};
