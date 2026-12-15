<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP-E review: a payment reference is unique among payments that still count. A voided payment keeps its record,
 * but the same bank operation can be registered again with the right values.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('obligation_payments', function (Blueprint $t) {
            $t->string('active_reference_key', 100)->nullable()->storedAs("CASE WHEN state = 'confirmed' THEN reference_key ELSE NULL END");
            $t->unique(['establishment_id', 'method', 'active_reference_key'], 'obligation_payment_active_reference_once');
        });

        // The new index also serves the establishment foreign key, so the old one can only go afterwards.
        Schema::table('obligation_payments', function (Blueprint $t) {
            $t->dropUnique('obligation_payment_reference_once');
        });
    }

    public function down(): void
    {
        Schema::table('obligation_payments', function (Blueprint $t) {
            $t->unique(['establishment_id', 'method', 'reference_key'], 'obligation_payment_reference_once');
        });

        Schema::table('obligation_payments', function (Blueprint $t) {
            $t->dropUnique('obligation_payment_active_reference_once');
            $t->dropColumn('active_reference_key');
        });
    }
};
