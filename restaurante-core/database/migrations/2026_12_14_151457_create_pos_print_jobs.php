<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POS-H printing (PR-15, RN-22): each copy of a receipt or kitchen ticket is a job with its result.
 * Copies after one that printed (or may have printed) are identified reprints, never a new sale.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->enum('document_type', ['sale_receipt', 'kitchen_ticket']);
            $t->unsignedBigInteger('document_id');
            $t->unsignedInteger('copy_number');
            $t->enum('copy_kind', ['original', 'reprint']);
            $t->enum('state', ['pending', 'printed', 'failed', 'uncertain'])->default('pending');
            $t->unsignedInteger('version')->default(1);
            $t->string('reason', 500)->nullable();
            foreach (['requested_by' => 'users', 'device_id' => 'devices', 'command_id' => 'pos_commands'] as $column => $table) {
                $t->unsignedBigInteger($column);
                $t->foreign([$column, 'establishment_id'], 'print_jobs_'.$column.'_fk')->references(['id', 'establishment_id'])->on($table)->restrictOnDelete();
            }
            $t->timestamp('requested_at');
            $t->unsignedBigInteger('resolved_by')->nullable();
            $t->foreign(['resolved_by', 'establishment_id'], 'print_jobs_resolved_by_fk')->references(['id', 'establishment_id'])->on('users')->restrictOnDelete();
            $t->timestamp('resolved_at')->nullable();
            $t->string('result_note', 300)->nullable();
            $t->unique(['establishment_id', 'document_type', 'document_id', 'copy_number'], 'print_jobs_copy_unique');
            $t->unique('command_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_jobs');
    }
};
