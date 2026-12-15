<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEV-A print queue (PR-15, RN-22, TS-53): printers configured in the ADM, a persistent queue served by the local print
 * service, and an explicit result (sent, failed, uncertain) instead of blind retries.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printer_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('device_id');
            $t->foreign(['device_id', 'establishment_id'], 'printer_settings_device_fk')->references(['id', 'establishment_id'])->on('devices')->restrictOnDelete();
            $t->enum('connection', ['network', 'share']);
            $t->string('target', 200);
            $t->unsignedTinyInteger('columns');
            $t->enum('encoding', ['cp860', 'cp858', 'ascii']);
            $t->boolean('cut')->default(true);
            $t->boolean('kitchen_auto')->default(false);
            $t->unsignedInteger('version')->default(1);
            $t->unsignedBigInteger('updated_by');
            $t->foreign(['updated_by', 'establishment_id'], 'printer_settings_user_fk')->references(['id', 'establishment_id'])->on('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique('device_id');
        });

        // POS and KDS: the printer their copies go to; none means printing through the browser, as before.
        Schema::table('devices', function (Blueprint $t) {
            $t->unsignedBigInteger('printer_id')->nullable()->after('kind');
            $t->foreign(['printer_id', 'establishment_id'], 'devices_printer_fk')->references(['id', 'establishment_id'])->on('devices')->restrictOnDelete();
        });

        Schema::table('print_jobs', function (Blueprint $t) {
            $t->enum('document_type', ['sale_receipt', 'kitchen_ticket', 'printer_test'])->change();
            $t->enum('state', ['pending', 'queued', 'sending', 'sent', 'printed', 'failed', 'uncertain'])->default('pending')->change();
            $t->enum('origin', ['manual', 'auto', 'test'])->default('manual')->after('copy_kind');
            $t->unsignedBigInteger('printer_id')->nullable()->after('device_id');
            $t->foreign(['printer_id', 'establishment_id'], 'print_jobs_printer_fk')->references(['id', 'establishment_id'])->on('devices')->restrictOnDelete();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestamp('available_at')->nullable();
            $t->timestamp('claimed_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->string('last_error', 300)->nullable();
            $t->index(['state', 'available_at'], 'print_jobs_queue_index');
        });
        // Automatic copies (kitchen on dispatch, test page) have no terminal and no command of their own.
        DB::statement('ALTER TABLE print_jobs MODIFY device_id BIGINT UNSIGNED NULL, MODIFY command_id BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        DB::table('print_jobs')->whereIn('state', ['queued', 'sending', 'sent'])->update(['state' => 'uncertain']);
        DB::table('print_jobs')->where('document_type', 'printer_test')->delete();
        DB::table('print_jobs')->whereNull('device_id')->orWhereNull('command_id')->delete();
        DB::statement('ALTER TABLE print_jobs MODIFY device_id BIGINT UNSIGNED NOT NULL, MODIFY command_id BIGINT UNSIGNED NOT NULL');
        Schema::table('print_jobs', function (Blueprint $t) {
            $t->dropForeign('print_jobs_printer_fk');
            $t->dropIndex('print_jobs_queue_index');
            $t->dropColumn(['origin', 'printer_id', 'attempts', 'available_at', 'claimed_at', 'sent_at', 'last_error']);
            $t->enum('state', ['pending', 'printed', 'failed', 'uncertain'])->default('pending')->change();
            $t->enum('document_type', ['sale_receipt', 'kitchen_ticket'])->change();
        });
        Schema::table('devices', function (Blueprint $t) {
            $t->dropForeign('devices_printer_fk');
            $t->dropColumn('printer_id');
        });
        Schema::dropIfExists('printer_settings');
    }
};
