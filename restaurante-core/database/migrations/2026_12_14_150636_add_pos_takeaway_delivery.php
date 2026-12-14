<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POS-H (PR-14): takeaway and delivery reuse the service account (atendimento) with its own channel,
 * customer data and fulfilment states. The delivery fee is a separate item without product or stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_zones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->string('code', 40);
            $t->string('name', 120);
            $t->unsignedBigInteger('fee_cents');
            $t->boolean('active')->default(true);
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
            $t->unique(['id', 'establishment_id']);
        });
        Schema::table('service_accounts', function (Blueprint $t) {
            $t->enum('channel', ['table', 'takeaway', 'delivery'])->default('table')->after('establishment_id');
            $t->string('customer_name', 120)->nullable();
            $t->string('contact', 60)->nullable();
            $t->string('address', 300)->nullable();
            $t->unsignedBigInteger('delivery_zone_id')->nullable();
            $t->foreign(['delivery_zone_id', 'establishment_id'], 'service_accounts_zone_fk')->references(['id', 'establishment_id'])->on('delivery_zones')->restrictOnDelete();
            $t->string('instructions', 300)->nullable();
            $t->timestamp('expected_at')->nullable();
            $t->string('courier', 120)->nullable();
            $t->enum('fulfilment', ['picked_up', 'dispatched', 'delivered', 'failed', 'cancelled'])->nullable();
            $t->unsignedBigInteger('dispatched_by')->nullable();
            $t->foreign(['dispatched_by', 'establishment_id'], 'service_accounts_dispatched_fk')->references(['id', 'establishment_id'])->on('users')->restrictOnDelete();
            $t->timestamp('dispatched_at')->nullable();
            $t->unsignedBigInteger('fulfilled_by')->nullable();
            $t->foreign(['fulfilled_by', 'establishment_id'], 'service_accounts_fulfilled_fk')->references(['id', 'establishment_id'])->on('users')->restrictOnDelete();
            $t->timestamp('fulfilled_at')->nullable();
            $t->string('failure_reason', 300)->nullable();
        });
        Schema::table('service_items', function (Blueprint $t) {
            $t->enum('kind', ['product', 'delivery_fee'])->default('product')->after('service_account_id');
            $t->unsignedBigInteger('product_id')->nullable()->change();
        });
        Schema::table('sale_lines', fn (Blueprint $t) => $t->unsignedBigInteger('product_id')->nullable()->change());
        // Cancelling a whole order cancels several items under one command.
        Schema::table('service_item_cancellations', function (Blueprint $t) {
            $t->unique(['command_id', 'service_item_id'], 'service_cancellation_command_item_unique');
            $t->dropUnique(['command_id']);
        });
        DB::statement("ALTER TABLE service_items ADD CONSTRAINT service_item_kind_product CHECK ((kind = 'product') = (product_id IS NOT NULL))");
        DB::statement("ALTER TABLE service_accounts ADD CONSTRAINT service_account_channel_data CHECK (channel = 'table'
            OR (customer_name IS NOT NULL AND (channel = 'takeaway' OR (contact IS NOT NULL AND address IS NOT NULL AND delivery_zone_id IS NOT NULL))))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE service_accounts DROP CHECK service_account_channel_data');
        DB::statement('ALTER TABLE service_items DROP CHECK service_item_kind_product');
        // Fails if an order cancellation already recorded several items under one command; keep the migration then.
        Schema::table('service_item_cancellations', function (Blueprint $t) {
            $t->unique('command_id');
            $t->dropUnique('service_cancellation_command_item_unique');
        });
        // product_id stays nullable on rollback: delivery fee lines may already exist in sales.
        Schema::table('service_items', fn (Blueprint $t) => $t->dropColumn('kind'));
        Schema::table('service_accounts', function (Blueprint $t) {
            $t->dropForeign('service_accounts_zone_fk');
            $t->dropForeign('service_accounts_dispatched_fk');
            $t->dropForeign('service_accounts_fulfilled_fk');
            $t->dropIndex('service_accounts_zone_fk');
            $t->dropIndex('service_accounts_dispatched_fk');
            $t->dropIndex('service_accounts_fulfilled_fk');
            $t->dropColumn(['channel', 'customer_name', 'contact', 'address', 'delivery_zone_id', 'instructions', 'expected_at', 'courier',
                'fulfilment', 'dispatched_by', 'dispatched_at', 'fulfilled_by', 'fulfilled_at', 'failure_reason']);
        });
        Schema::dropIfExists('delivery_zones');
    }
};
