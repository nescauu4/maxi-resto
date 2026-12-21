<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OPS-A backups and restore rehearsals (doc 16, TS-56, ADM-06, NF-06): what each copy and rehearsal did, for the
 * ADM evidence. The copies themselves live outside the database, each one described by its own manifest.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_runs', function (Blueprint $t) {
            $t->id();
            $t->enum('kind', ['full', 'incremental']);
            $t->enum('state', ['running', 'verified', 'failed', 'removed']);
            $t->string('folder', 255)->nullable();
            $t->unsignedBigInteger('bytes')->default(0);
            $t->string('binlog_file', 64)->nullable();
            $t->unsignedBigInteger('binlog_position')->nullable();
            $t->json('files')->nullable();
            $t->text('error')->nullable();
            $t->dateTime('started_at');
            $t->dateTime('finished_at')->nullable();
            $t->index(['kind', 'state', 'started_at']);
        });

        Schema::create('restore_rehearsals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('backup_run_id')->nullable()->constrained()->nullOnDelete();
            $t->string('backup_folder', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->enum('state', ['running', 'passed', 'failed']);
            $t->dateTime('target_at')->nullable();
            $t->dateTime('restored_until')->nullable();
            $t->unsignedInteger('duration_seconds')->nullable();
            $t->unsignedInteger('data_loss_seconds')->nullable();
            $t->json('checks')->nullable();
            $t->string('report_path', 255)->nullable();
            $t->text('error')->nullable();
            $t->dateTime('started_at');
            $t->dateTime('finished_at')->nullable();
            $t->index(['state', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restore_rehearsals');
        Schema::dropIfExists('backup_runs');
    }
};
