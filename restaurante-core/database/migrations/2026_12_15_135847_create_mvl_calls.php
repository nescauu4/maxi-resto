<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MVL-C: the customer calls the waiter or asks for the bill from the table QR (OP-03, MVL-04, AC-18, TS-30). One active
 * call per session and kind, enforced by the database; one responsible staff member; history kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qr_calls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->unique(['id', 'establishment_id']);
            $this->reference($t, 'qr_session_id', 'qr_sessions');
            $this->reference($t, 'restaurant_table_id', 'restaurant_tables');
            $this->optional($t, 'service_account_id', 'service_accounts');
            $t->enum('kind', ['waiter', 'bill']);
            $t->enum('state', ['open', 'accepted', 'done', 'cancelled', 'expired']);
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('created_at');
            $this->optional($t, 'accepted_by', 'users');
            $t->timestamp('accepted_at')->nullable();
            $this->optional($t, 'done_by', 'users');
            $t->timestamp('done_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('active_key', 40)->nullable()->storedAs("CASE WHEN state IN ('open', 'accepted') THEN CONCAT(qr_session_id, ':', kind) ELSE NULL END")->unique();
            $t->index(['establishment_id', 'state']);
        });
    }

    private function reference(Blueprint $t, string $column, string $table): void
    {
        $t->unsignedBigInteger($column);
        $t->foreign([$column, 'establishment_id'], 'qr_calls_'.$column.'_fk')->references(['id', 'establishment_id'])->on($table)->restrictOnDelete();
    }

    private function optional(Blueprint $t, string $column, string $table): void
    {
        $t->unsignedBigInteger($column)->nullable();
        $t->foreign([$column, 'establishment_id'], 'qr_calls_'.$column.'_fk')->references(['id', 'establishment_id'])->on($table)->restrictOnDelete();
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_calls');
    }
};
