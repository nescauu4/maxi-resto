<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MVL-A: the waiter forwards the bill to the cash desk. A request is only a notice: it never creates a sale or a
 * payment (PG-06, AC-04). One open request per table service; repeating it keeps the first one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_accounts', function (Blueprint $t) {
            $t->timestamp('bill_requested_at')->nullable();
            $t->unsignedBigInteger('bill_requested_by')->nullable();
            $t->foreign(['bill_requested_by', 'establishment_id'], 'service_accounts_bill_requester_fk')->references(['id', 'establishment_id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('service_accounts', function (Blueprint $t) {
            $t->dropForeign('service_accounts_bill_requester_fk');
            $t->dropIndex('service_accounts_bill_requester_fk');
            $t->dropColumn(['bill_requested_at', 'bill_requested_by']);
        });
    }
};
