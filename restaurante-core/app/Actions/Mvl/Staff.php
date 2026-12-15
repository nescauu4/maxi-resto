<?php

namespace App\Actions\Mvl;

use App\Actions\Pos\ExecuteCommand;
use App\Actions\Pos\TableService;
use App\Models\RestaurantTable;
use App\Models\ServiceAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Mobile staff (MVL-A): the waiter works on the same table services, kitchen tickets and catalogue as the POS,
 * with their own login and without a cash desk. Nothing here receives money (PG-06, AC-04).
 */
final class Staff
{
    public function __construct(private ExecuteCommand $commands, private TableService $tables) {}

    /** Open table service for a table, if any (an open account that holds the table now). */
    public static function openAccount(int $establishment, int $tableId): ?int
    {
        return DB::table('service_account_tables')->join('service_accounts', 'service_accounts.id', '=', 'service_account_tables.service_account_id')
            ->where('service_account_tables.establishment_id', $establishment)->where('service_account_tables.restaurant_table_id', $tableId)
            ->whereNull('service_account_tables.released_at')->where('service_accounts.state', 'open')->value('service_accounts.id');
    }

    /**
     * Tapping a table opens its service or resumes the one already open (MVL-01). Two waiters tapping the same free
     * table at once: the table lock lets one open it; the other is taken to that same service.
     *
     * @return array{type: string, id: int, resumed: bool}
     */
    public function openOrResume(User $actor, array $data): array
    {
        $table = RestaurantTable::where('establishment_id', $actor->establishment_id)->findOrFail(is_numeric($data['table_id'] ?? null) ? (int) $data['table_id'] : 0);
        if ($existing = self::openAccount($actor->establishment_id, $table->id)) {
            return ['type' => 'service_account', 'id' => $existing, 'resumed' => true];
        }
        try {
            $result = $this->tables->open($actor, null, ['tables' => [$table->id], 'guests' => $data['guests'] ?? null, 'command_key' => $data['command_key'] ?? null]);
        } catch (HttpException $e) {
            $existing = $e->getStatusCode() === 409 ? self::openAccount($actor->establishment_id, $table->id) : null;
            if (! $existing) {
                throw $e;
            }

            return ['type' => 'service_account', 'id' => $existing, 'resumed' => true];
        }

        return ['type' => 'service_account', 'id' => $result['id'], 'resumed' => false];
    }

    /**
     * «Pedir a conta»: a notice to the cash desk, never a sale or payment. Repeating it while it is still pending keeps
     * the first request and its author; after a sale a new request can be made for what is left.
     */
    public function requestBill(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'orders.create', 'mvl.bill.requested', $data, function () use ($actor, $data) {
            $account = $this->tables->account($actor, $data);
            abort_unless($account->channel === 'table', 409, 'O pedido de conta é só para mesas.');
            abort_unless($account->items->contains(fn ($item) => $item->remaining()->isPositive()), 409, 'Não há consumo por cobrar nesta mesa.');
            if ($account->billPending()) {
                return ['type' => 'service_account', 'id' => $account->id, 'repeated' => true,
                    'requested_at' => $account->bill_requested_at->toIso8601String(), 'requested_by' => $account->bill_requested_by];
            }
            $account->update(['bill_requested_at' => now(), 'bill_requested_by' => $actor->id]);

            return ['type' => 'service_account', 'id' => $account->id, 'repeated' => false,
                'requested_at' => $account->bill_requested_at->toIso8601String(), 'requested_by' => $actor->id];
        });
    }

    /** Version of the open table service, for forms that act on it. */
    public static function account(User $actor, int $id): ServiceAccount
    {
        return ServiceAccount::where('establishment_id', $actor->establishment_id)->where('channel', 'table')->findOrFail($id);
    }
}
