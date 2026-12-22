<?php

namespace App\Actions\Operations;

use App\Models\Establishment;
use App\Models\Sale;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Clean base to start for real (DEC-026): everything typed during the rehearsal goes, in one transaction; the restaurant,
 * the administrator who asked for it, the permissions and the record of the copies stay. A table created later is emptied
 * unless it is listed here. Once there are real sales this can never run again.
 */
class CleanBase
{
    /** Kept whole. */
    private const KEPT = ['migrations', 'permissions', 'roles', 'permission_role', 'establishments', 'backup_runs', 'restore_rehearsals'];

    /** Kept only for the administrator. */
    private const OWN = ['users' => 'id', 'user_establishment' => 'user_id', 'role_user' => 'user_id', 'permission_user' => 'user_id'];

    private const COUNTED = ['sales' => 'vendas', 'invoices' => 'faturas e notas de crédito de ensaio', 'service_accounts' => 'atendimentos de mesa, takeaway e entrega',
        'products' => 'produtos', 'restaurant_tables' => 'mesas', 'devices' => 'dispositivos (caixas, cozinha, impressoras e TVs)', 'customers' => 'clientes',
        'suppliers' => 'fornecedores', 'purchase_orders' => 'compras', 'stock_movements' => 'movimentos de stock', 'tv_media' => 'imagens e vídeos das TVs'];

    /** Why the base cannot be cleaned, or null when it can. */
    public function refusal(int $establishmentId): ?string
    {
        $live = Establishment::whereKey($establishmentId)->value('live_at');

        return $live !== null && Sale::where('establishment_id', $establishmentId)->exists()
            ? 'Esta base já tem vendas reais, feitas depois da limpeza. As vendas e as faturas reais nunca se apagam.' : null;
    }

    /** @return array<string, int> What would be deleted, by name, without the empty ones. */
    public function preview(User $admin): array
    {
        $counts = collect(self::COUNTED)->mapWithKeys(fn (string $label, string $table) => [$label => DB::table($table)->count()]);

        return $counts->put('contas de utilizador, além da sua', User::whereKeyNot($admin->id)->count())->filter()->all();
    }

    public function run(User $admin, string $copy): void
    {
        $tables = array_values(array_diff(Schema::getTableListing(DB::getDatabaseName(), false), self::KEPT, array_keys(self::OWN)));
        try {
            DB::transaction(function () use ($admin, $copy, $tables) {
                // Every operation of the restaurant takes this lock first, so nothing is written meanwhile.
                Establishment::whereKey($admin->establishment_id)->lockForUpdate()->firstOrFail();
                if ($problem = $this->refusal($admin->establishment_id)) {
                    throw new RuntimeException($problem);
                }
                DB::statement('SET FOREIGN_KEY_CHECKS=0');
                foreach ($tables as $table) {
                    DB::table($table)->delete();
                }
                foreach (self::OWN as $table => $column) {
                    DB::table($table)->where($column, '<>', $admin->id)->delete();
                }
                DB::table('restore_rehearsals')->where('user_id', '<>', $admin->id)->update(['user_id' => null]);
                Establishment::whereKey($admin->establishment_id)->update(['stock_started_at' => null, 'live_at' => now()]);
                Audit::record($admin, 'operations.base_cleaned', context: ['source' => $copy, 'reason' => 'Base limpa para começar a operação real.']);
            });
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
        // DDL commits by itself, so the numbers restart only once everything above is final.
        if (DB::transactionLevel() === 0) {
            foreach (array_filter($tables, fn (string $table) => $table !== 'audit_events' && Schema::hasColumn($table, 'id')) as $table) {
                rescue(fn () => DB::statement("ALTER TABLE `$table` AUTO_INCREMENT = 1"), report: false);
            }
        }
        Storage::disk('local')->deleteDirectory('tv');
    }
}
