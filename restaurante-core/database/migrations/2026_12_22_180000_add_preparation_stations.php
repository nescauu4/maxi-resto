<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Preparation stations (DEC-027): each category is prepared in the kitchen or at the snack bar, and each station can have
 * its own automatic printer. A ticket line keeps the station it was sent with. The kitchen display stays one (OP-04).
 */
return new class extends Migration
{
    private const STATIONS = ['kitchen', 'snack_bar'];

    public function up(): void
    {
        Schema::table('categories', fn (Blueprint $t) => $t->enum('station', self::STATIONS)->default('kitchen')->after('name'));
        Schema::table('kitchen_ticket_lines', fn (Blueprint $t) => $t->enum('station', self::STATIONS)->default('kitchen')->after('unit'));
        Schema::table('printer_settings', fn (Blueprint $t) => $t->enum('station', self::STATIONS)->nullable()->after('kitchen_auto'));
        DB::table('printer_settings')->where('kitchen_auto', true)->update(['station' => 'kitchen']);
        Schema::table('printer_settings', fn (Blueprint $t) => $t->dropColumn('kitchen_auto'));
        Schema::table('print_jobs', fn (Blueprint $t) => $t->enum('document_type', ['sale_receipt', 'kitchen_ticket', 'snack_bar_ticket', 'printer_test', 'invoice', 'drawer'])->change());
    }

    public function down(): void
    {
        DB::table('print_jobs')->where('document_type', 'snack_bar_ticket')->delete();
        Schema::table('print_jobs', fn (Blueprint $t) => $t->enum('document_type', ['sale_receipt', 'kitchen_ticket', 'printer_test', 'invoice', 'drawer'])->change());
        Schema::table('printer_settings', fn (Blueprint $t) => $t->boolean('kitchen_auto')->default(false)->after('cut'));
        DB::table('printer_settings')->where('station', 'kitchen')->update(['kitchen_auto' => true]);
        Schema::table('printer_settings', fn (Blueprint $t) => $t->dropColumn('station'));
        Schema::table('kitchen_ticket_lines', fn (Blueprint $t) => $t->dropColumn('station'));
        Schema::table('categories', fn (Blueprint $t) => $t->dropColumn('station'));
    }
};
