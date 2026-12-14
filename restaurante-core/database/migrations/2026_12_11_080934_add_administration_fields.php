<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->string('legal_name', 160)->nullable();
            $table->string('contact', 120)->nullable();
            $table->string('address', 255)->nullable();
            $table->unsignedInteger('version')->default(1);
        });
        foreach (['halls', 'restaurant_tables', 'devices'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unsignedInteger('version')->default(1));
        }
        Schema::table('devices', fn (Blueprint $table) => $table->timestamp('credential_issued_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('devices', fn (Blueprint $table) => $table->dropColumn('credential_issued_at'));
        foreach (['halls', 'restaurant_tables', 'devices'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('version'));
        }
        Schema::table('establishments', fn (Blueprint $table) => $table->dropColumn(['legal_name', 'contact', 'address', 'version']));
    }
};
