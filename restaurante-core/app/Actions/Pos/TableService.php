<?php

namespace App\Actions\Pos;

use App\Actions\Erp\Consumption;
use App\Actions\Printing\PrintQueue;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketLine;
use App\Models\PaymentAttempt;
use App\Models\PaymentRefund;
use App\Models\Product;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\ServiceAccount;
use App\Models\ServiceItem;
use App\Models\User;
use App\Support\Money;
use App\Support\PosTerminal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Table service (POS-F): consumption before the bill, joined/released tables, item transfers,
 * account merges, split by items into sales and closing. Sales created here reuse the counter
 * payment, correction and refund flows. POS-G: items are sent to the kitchen (KDS) in tickets; cancelling
 * or transferring a sent portion keeps the kitchen history.
 */
final class TableService
{
    public const MAX_ITEMS = 200;

    public function __construct(private ExecuteCommand $commands, private CashRegister $cash, private ManagerApproval $approval, private Orders $orders, private Consumption $consumption) {}

    public function open(User $actor, ?PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.table.opened', $data, function () use ($actor, $data) {
            Validator::make($data, ['tables' => ['required', 'array', 'min:1', 'max:10'], 'tables.*' => ['integer', 'distinct'],
                'guests' => ['nullable', 'integer', 'min:1', 'max:500']])->validate();
            $tables = RestaurantTable::where('establishment_id', $actor->establishment_id)->whereIn('id', $data['tables'])->with('hall')->get();
            abort_unless($tables->count() === count($data['tables']), 404);
            $account = $this->openFor($actor, $tables, $data['guests'] ?? null);

            return ['type' => 'service_account', 'id' => $account->id, 'tables' => $tables->pluck('code')->all(), 'guests' => $account->guests];
        });
    }

    public function addTable(User $actor, ?PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.table.joined', $data, function () use ($actor, $data) {
            $account = $this->tableAccount($actor, $data);
            $table = RestaurantTable::where('establishment_id', $actor->establishment_id)->with('hall')->findOrFail($data['table_id'] ?? 0);
            $this->assign($actor, $account, $table);
            $this->touch($account);

            return ['type' => 'service_account', 'id' => $account->id, 'table' => $table->code];
        });
    }

    public function releaseTable(User $actor, ?PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.table.released', $data, function () use ($actor, $data) {
            $account = $this->tableAccount($actor, $data);
            $assignments = DB::table('service_account_tables')->where('service_account_id', $account->id)->whereNull('released_at');
            $assignment = (clone $assignments)->where('restaurant_table_id', $data['table_id'] ?? 0)->first();
            abort_unless($assignment, 404);
            abort_if((clone $assignments)->count() < 2, 409, 'Um atendimento aberto mantém pelo menos uma mesa. Encerre o atendimento ou junte-o a outro.');
            DB::table('service_account_tables')->where('id', $assignment->id)->update(['released_at' => now(), 'released_by' => $actor->id]);
            $this->touch($account);

            return ['type' => 'service_account', 'id' => $account->id, 'released_table_id' => $assignment->restaurant_table_id];
        });
    }

    public function item(User $actor, ?PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.table.item', $data, function () use ($actor, $data) {
            $account = $this->account($actor, $data);
            Validator::make($data, ['product_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:300']])->validate();
            $product = $this->orders->product($actor, (int) $data['product_id']);
            $quantity = Orders::quantity($product->base_unit, $data['quantity'] ?? null);
            $item = $this->addItem($actor, $account, $product, $this->orders->snapshot($product, $quantity), $data['note'] ?? null);
            $this->touch($account);

            return ['type' => 'service_account', 'id' => $account->id, 'item_id' => $item->id, 'quantity' => $item->quantity,
                'unit_price' => $item->unit_price, 'total_cents' => $item->total_cents];
        });
    }

    /** «Enviar para a cozinha»: one KDS ticket with the selected portions not sent before. Paying is independent of preparation. */
    public function send(User $actor, ?PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.table.sent', $data, function (int $command) use ($actor, $data) {
            $account = $this->account($actor, $data);
            $portions = $this->selected($account, $data, fn (ServiceItem $item) => $item->unsent(), 'ainda está por enviar');
            $ticket = $this->dispatch($actor, $command, $account, $portions);
            $this->touch($account);

            return ['type' => 'service_account', 'id' => $account->id, 'kitchen_ticket_id' => $ticket->id, 'number' => $ticket->number,
                'lines' => $portions->map(fn ($portion) => [$portion['item']->id, $portion['quantity']])->values()->all()];
        });
    }

    public function cancelItem(User $actor, ?PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.table.item.cancelled', $data, function (int $command) use ($actor, $data) {
            $account = $this->account($actor, $data);
            Validator::make($data, ['physical_state' => ['required', Rule::in(['not_used', 'used'])],
                'destination' => ['required_if:physical_state,used', 'nullable', 'string', 'max:300']])->validate();
            $item = $account->items()->findOrFail($data['item_id'] ?? 0);
            $quantity = $this->portion($item, $data['quantity'] ?? null, 'quantity');
            $this->approval->consume($actor, $command, 'service_item_cancel', ['account_id' => $account->id, 'version' => $account->version,
                'item_id' => $item->id, 'quantity' => $quantity, 'physical_state' => $data['physical_state']], $data, 'sales.reverse.approve');
            $sent = $this->cancelPortion($actor, $command, $item, $quantity, $data['physical_state'], $data['destination'] ?? null);
            $this->touch($account);

            return ['type' => 'service_account', 'id' => $account->id, 'item_id' => $item->id, 'cancelled' => $quantity, 'sent_cancelled' => $sent['sent'],
                'stock_returned' => $sent['returned']];
        });
    }

    public function transfer(User $actor, ?PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.table.transferred', $data, function (int $command) use ($actor, $data) {
            $source = $this->tableAccount($actor, $data);
            $target = $this->target($actor, $source, $data);
            $portions = $this->portions($source, $data);
            $this->approval->consume($actor, $command, 'service_transfer', ['account_id' => $source->id, 'version' => $source->version,
                'target_account_id' => $target->id, 'items' => $portions->map(fn ($portion) => [$portion['item']->id, $portion['quantity']])->values()->all()], $data, 'orders.transfer');
            $moved = $this->move($actor, $portions, $target);
            $this->touch($source);
            $this->touch($target);

            return ['type' => 'service_account', 'id' => $source->id, 'target_account_id' => $target->id, 'moved' => $moved];
        });
    }

    public function merge(User $actor, ?PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.table.merged', $data, function (int $command) use ($actor, $data) {
            $source = $this->tableAccount($actor, $data);
            $target = $this->target($actor, $source, $data);
            abort_unless($this->settled($source), 409, 'Liquide ou resolva as vendas deste atendimento antes de o juntar a outro.');
            $portions = $source->items->filter(fn (ServiceItem $item) => $item->remaining()->isPositive())
                ->map(fn (ServiceItem $item) => ['item' => $item, 'quantity' => (string) $item->remaining()]);
            $tables = DB::table('service_account_tables')->where('service_account_id', $source->id)->whereNull('released_at')->pluck('restaurant_table_id');
            $this->approval->consume($actor, $command, 'service_merge', ['account_id' => $source->id, 'version' => $source->version,
                'target_account_id' => $target->id, 'tables' => $tables->all(),
                'items' => $portions->map(fn ($portion) => [$portion['item']->id, $portion['quantity']])->values()->all()], $data, 'orders.transfer');
            $moved = $this->move($actor, $portions, $target);
            DB::table('service_account_tables')->where('service_account_id', $source->id)->whereNull('released_at')->update(['released_at' => now(), 'released_by' => $actor->id]);
            foreach (RestaurantTable::whereIn('id', $tables)->with('hall')->get() as $table) {
                $this->assign($actor, $target, $table);
            }
            $source->update(['state' => 'merged', 'merged_into_id' => $target->id, 'closed_by' => $actor->id, 'closed_at' => now(), 'version' => $source->version + 1]);
            $this->touch($target);

            return ['type' => 'service_account', 'id' => $target->id, 'merged_account_id' => $source->id, 'moved' => $moved, 'tables' => $tables->all()];
        });
    }

    public function sell(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'sales.confirm', 'pos.table.sold', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->cash->active($actor, $terminal);
            $account = $this->account($actor, $data);
            $portions = $this->portions($account, $data);
            $lines = [];
            $total = 0;
            foreach ($portions as $portion) {
                $item = $portion['item'];
                $sold = BigDecimal::of($item->sold_quantity);
                // Cumulative rounding: the sum of all sold portions equals the item's full price.
                $cents = Money::line((string) $sold->plus($portion['quantity']), $item->unit_price) - Money::line((string) $sold, $item->unit_price);
                $total += $cents;
                abort_if($total > Money::MAX_CENTS, 422, 'O total excede o limite de ensaio.');
                $lines[] = ['item' => $item, 'quantity' => $portion['quantity'], 'cents' => $cents];
            }
            $discount = $this->discount($actor, $command, $account, $lines, $total, $data);
            $shares = $discount > 0 ? Money::allocate($discount, array_map(fn ($line) => $line['cents'], $lines)) : array_fill(0, count($lines), 0);
            $sale = Sale::create(['establishment_id' => $actor->establishment_id, 'service_account_id' => $account->id, 'cash_session_id' => $session->id,
                'operator_id' => $actor->id, 'total_cents' => $total - $discount, 'discount_cents' => $discount, 'paid_cents' => 0, 'version' => 1, 'confirmed_at' => now()]);
            foreach ($lines as $index => $line) {
                $item = $line['item'];
                SaleLine::create(['establishment_id' => $actor->establishment_id, 'sale_id' => $sale->id, 'service_item_id' => $item->id,
                    'product_id' => $item->product_id, 'name' => $item->name, 'unit' => $item->unit, 'quantity' => $line['quantity'],
                    'unit_price' => $item->unit_price, 'price_version' => $item->price_version,
                    'gross_cents' => $line['cents'], 'discount_cents' => $shares[$index], 'total_cents' => $line['cents'] - $shares[$index]]);
                $item->sold_quantity = (string) BigDecimal::of($item->sold_quantity)->plus($line['quantity']);
                $item->save();
            }
            $this->touch($account);

            return ['type' => 'sale', 'id' => $sale->id, 'service_account_id' => $account->id, 'total_cents' => $total - $discount, 'discount_cents' => $discount,
                'lines' => collect($lines)->map(fn ($line) => [$line['item']->id, $line['quantity'], $line['cents']])->all()];
        });
    }

    /**
     * Optional discount on the portions being sold (POS-04, PG-07): amount or percentage of their value,
     * approved by someone with prices.change for exactly these portions and values.
     *
     * @param  list<array{item: ServiceItem, quantity: string, cents: int}>  $lines
     */
    private function discount(User $actor, int $command, ServiceAccount $account, array $lines, int $gross, array $data): int
    {
        if (blank($data['discount_kind'] ?? null)) {
            return 0;
        }
        Validator::make($data, ['discount_kind' => ['required', 'in:amount,percent']])->validate();
        if ($data['discount_kind'] === 'percent') {
            $percent = Money::decimal($data['discount_value'] ?? null, 'discount_value', 2, 3);
            abort_if(BigDecimal::of($percent)->isGreaterThan(100), 422, 'A percentagem não pode exceder 100.');
            $discount = BigDecimal::of($gross)->multipliedBy($percent)->dividedBy(100, 0, RoundingMode::HalfUp)->toInt();
        } else {
            $discount = Money::cents($data['discount_value'] ?? null, 'discount_value');
        }
        if ($discount <= 0) {
            throw ValidationException::withMessages(['discount_value' => 'Indique um desconto superior a zero ou não aplique desconto.']);
        }
        abort_if($discount > $gross, 422, 'O desconto não pode exceder o total.');
        $this->approval->consume($actor, $command, 'service_discount', ['account_id' => $account->id, 'version' => $account->version,
            'gross_cents' => $gross, 'discount_cents' => $discount, 'net_cents' => $gross - $discount,
            'lines' => array_map(fn ($line) => [$line['item']->id, $line['quantity'], $line['cents']], $lines)], $data, 'prices.change');

        return $discount;
    }

    public function close(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'sales.confirm', 'pos.table.closed', $data, function (int $command) use ($actor, $data) {
            $account = $this->tableAccount($actor, $data);
            abort_if($account->items->contains(fn (ServiceItem $item) => $item->remaining()->isPositive()), 409, 'Ainda há itens por cobrar, cancelar ou transferir.');
            abort_unless($this->settled($account), 409, 'Ainda há vendas por liquidar, pagamentos por confirmar ou crédito por devolver neste atendimento.');
            abort_if($account->awaitsKitchen(), 409, 'Ainda há pedidos na cozinha por entregar a este atendimento.');
            $stock = $this->consumption->handOver($actor, $command, $account, $data);
            $tables = DB::table('service_account_tables')->where('service_account_id', $account->id)->whereNull('released_at');
            $released = (clone $tables)->pluck('restaurant_table_id')->all();
            $tables->update(['released_at' => now(), 'released_by' => $actor->id]);
            $account->update(['state' => 'closed', 'closed_by' => $actor->id, 'closed_at' => now(), 'version' => $account->version + 1]);

            return ['type' => 'service_account', 'id' => $account->id, 'released_tables' => $released, 'stock_cost_cents' => $stock['cost_cents'] ?? 0];
        });
    }

    /** Open account (any channel) whose order can still change: not yet picked up, dispatched or closed. */
    public function account(User $actor, array $data): ServiceAccount
    {
        $account = ServiceAccount::where('establishment_id', $actor->establishment_id)->findOrFail($data['account_id'] ?? 0);
        ExecuteCommand::version($account, $data);
        abort_unless($account->state === 'open', 409, 'Este atendimento já foi encerrado.');
        abort_if($account->fulfilment !== null, 409, 'Este pedido já saiu para entrega e não pode ser alterado.');

        return $account;
    }

    private function tableAccount(User $actor, array $data): ServiceAccount
    {
        $account = $this->account($actor, $data);
        abort_unless($account->channel === 'table', 409, 'Esta ação é só para atendimentos de mesa. Use as ações do pedido takeaway/entrega.');

        return $account;
    }

    private function target(User $actor, ServiceAccount $source, array $data): ServiceAccount
    {
        Validator::make($data, ['target_account_id' => ['required', 'integer']])->validate();
        $target = ServiceAccount::where('establishment_id', $actor->establishment_id)->findOrFail($data['target_account_id']);
        abort_if($target->id === $source->id, 422, 'Escolha outro atendimento de destino.');
        abort_unless($target->state === 'open', 409, 'O atendimento de destino já foi encerrado.');
        abort_unless($target->channel === 'table', 409, 'Transferências e junções são só entre atendimentos de mesa.');

        return $target;
    }

    /**
     * New open table service holding these tables. Runs inside the caller's command (POS-F open, MVL-B approval).
     *
     * @param  Collection<int, RestaurantTable>  $tables
     */
    public function openFor(User $actor, Collection $tables, ?int $guests = null): ServiceAccount
    {
        $account = ServiceAccount::create(['establishment_id' => $actor->establishment_id, 'opened_by' => $actor->id, 'state' => 'open',
            'guests' => $guests, 'version' => 1, 'opened_at' => now()]);
        foreach ($tables as $table) {
            $this->assign($actor, $account, $table);
        }

        return $account;
    }

    /**
     * Item with a catalogue snapshot (Orders::snapshot) in an open service. Runs inside the caller's command.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function addItem(User $actor, ServiceAccount $account, Product $product, array $snapshot, ?string $note): ServiceItem
    {
        abort_if($account->items()->count() >= self::MAX_ITEMS, 422, 'Limite de '.self::MAX_ITEMS.' itens por atendimento neste ensaio.');

        return ServiceItem::create(collect($snapshot)->only(['name', 'unit', 'quantity', 'unit_price', 'price_version', 'product_version', 'total_cents'])->all()
            + ['establishment_id' => $actor->establishment_id, 'service_account_id' => $account->id, 'product_id' => $product->id,
                'added_by' => $actor->id, 'note' => $note, 'created_at' => now()]);
    }

    /**
     * One KDS ticket for these portions of items not sent before. Runs inside the caller's command.
     *
     * @param  Collection<int, array{item: ServiceItem, quantity: string}>  $portions
     */
    public function dispatch(User $actor, int $command, ServiceAccount $account, Collection $portions): KitchenTicket
    {
        $ticket = KitchenTicket::create(['establishment_id' => $actor->establishment_id, 'service_account_id' => $account->id,
            'number' => (int) KitchenTicket::where('establishment_id', $actor->establishment_id)->max('number') + 1,
            'label' => mb_substr($account->label(), 0, 200), 'state' => 'pending', 'version' => 1,
            'sent_by' => $actor->id, 'command_id' => $command, 'sent_at' => now()]);
        $stations = Product::whereIn('products.id', $portions->map(fn ($portion) => $portion['item']->product_id))
            ->join('categories', 'categories.id', '=', 'products.category_id')->pluck('categories.station', 'products.id');
        foreach ($portions as $portion) {
            $item = $portion['item'];
            $ticket->lines()->create(['establishment_id' => $actor->establishment_id, 'service_item_id' => $item->id, 'name' => $item->name,
                'unit' => $item->unit, 'station' => $stations[$item->product_id], 'quantity' => $portion['quantity'], 'note' => $item->note]);
            $item->sent_quantity = (string) BigDecimal::of($item->sent_quantity ?? '0')->plus($portion['quantity']);
            $item->save();
        }
        // DEV-A: automatic kitchen printing (OP-04), queued with the ticket and sent after the commit by the print service.
        app(PrintQueue::class)->enqueueKitchen($actor, $ticket);

        return $ticket;
    }

    private function assign(User $actor, ServiceAccount $account, RestaurantTable $table): void
    {
        abort_unless($table->active && $table->hall?->active, 409, 'A mesa '.$table->name.' está inativa.');
        $busy = DB::table('service_account_tables')->where('restaurant_table_id', $table->id)->whereNull('released_at')->exists();
        abort_if($busy, 409, 'A mesa '.$table->name.' já tem um atendimento ativo.');
        DB::table('service_account_tables')->insert(['establishment_id' => $actor->establishment_id, 'service_account_id' => $account->id,
            'restaurant_table_id' => $table->id, 'assigned_by' => $actor->id, 'assigned_at' => now()]);
    }

    public function touch(ServiceAccount $account): void
    {
        $account->version++;
        $account->save();
    }

    /** Validated portion of an item that is still unresolved. */
    private function portion(ServiceItem $item, mixed $value, string $field): string
    {
        $quantity = Orders::quantity($item->unit, $value, $field);
        abort_if(BigDecimal::of($quantity)->isGreaterThan($item->remaining()), 409, 'A quantidade de '.$item->name.' excede o que ainda está por resolver ('.Money::quantityDisplay((string) $item->remaining()).' '.$item->unit.').');

        return $quantity;
    }

    /**
     * Selected portions from a quantities[item_id] form; empty or zero entries are ignored.
     *
     * @return Collection<int, array{item: ServiceItem, quantity: string}>
     */
    private function portions(ServiceAccount $account, array $data): Collection
    {
        return $this->selected($account, $data, fn (ServiceItem $item) => $item->remaining(), 'ainda está por resolver');
    }

    /**
     * Selected portions limited by $available (whole units for products sold by unit).
     *
     * @param  Closure(ServiceItem): BigDecimal  $available
     * @return Collection<int, array{item: ServiceItem, quantity: string}>
     */
    private function selected(ServiceAccount $account, array $data, Closure $available, string $limitLabel): Collection
    {
        $selected = collect($data['quantities'] ?? [])->filter(fn ($value) => is_scalar($value) && trim((string) $value) !== '' && ! preg_match('/^0+(\.0+)?$/D', trim((string) $value)));
        if ($selected->isEmpty()) {
            throw ValidationException::withMessages(['quantities' => 'Indique a quantidade de pelo menos um item.']);
        }
        $items = $account->items()->whereIn('id', $selected->keys())->get()->keyBy('id');
        abort_unless($items->count() === $selected->count(), 404);

        return $selected->map(function ($value, $id) use ($items, $available, $limitLabel) {
            $item = $items[$id];
            $quantity = Orders::quantity($item->unit, trim((string) $value), 'quantities.'.$id);
            abort_if(BigDecimal::of($quantity)->isGreaterThan($available($item)), 409, 'A quantidade de '.$item->name.' excede o que '.$limitLabel.' ('.Money::quantityDisplay((string) $available($item)).' '.$item->unit.').');

            return ['item' => $item, 'quantity' => $quantity];
        })->values();
    }

    /**
     * Moves unresolved portions to the target account; the copy keeps the accepted price and points to its origin.
     *
     * @param  Collection<int, array{item: ServiceItem, quantity: string}>  $portions
     * @return list<array{0: int, 1: int, 2: string}>
     */
    private function move(User $actor, Collection $portions, ServiceAccount $target): array
    {
        $moved = [];
        foreach ($portions as $portion) {
            $item = $portion['item'];
            $kitchen = [];
            $sent = $this->detach($actor, $item, $portion['quantity'], function (KitchenTicketLine $line, string $quantity) use (&$kitchen) {
                $line->transferred_quantity = (string) BigDecimal::of($line->transferred_quantity)->plus($quantity);
                $kitchen[] = [$line, $quantity];
            }, cancels: false);
            $item->transferred_quantity = (string) BigDecimal::of($item->transferred_quantity)->plus($portion['quantity']);
            $item->save();
            $copy = ServiceItem::create($item->only(['establishment_id', 'product_id', 'name', 'unit', 'unit_price', 'price_version', 'product_version', 'note'])
                + ['service_account_id' => $target->id, 'origin_item_id' => $item->id, 'added_by' => $actor->id, 'quantity' => $portion['quantity'],
                    'sent_quantity' => $sent, 'total_cents' => Money::line($portion['quantity'], $item->unit_price), 'created_at' => now()]);
            // Food already sent keeps being prepared in the same ticket, now labelled for the destination.
            foreach ($kitchen as [$line, $quantity]) {
                KitchenTicketLine::create(['establishment_id' => $line->establishment_id, 'kitchen_ticket_id' => $line->kitchen_ticket_id,
                    'service_item_id' => $copy->id, 'origin_line_id' => $line->origin_line_id ?? $line->id, 'name' => $line->name, 'unit' => $line->unit,
                    'station' => $line->station, 'quantity' => $quantity, 'note' => $line->note,
                    'transfer_note' => mb_substr('Transferido para '.$target->label(), 0, 300)]);
                $this->bump($line->ticket);
            }
            $moved[] = [$item->id, $copy->id, $portion['quantity']];
        }

        return $moved;
    }

    /**
     * Cancels every unsold quantity of the account (order cancellation), keeping kitchen history.
     *
     * @return list<array{0: int, 1: string, 2: string}>
     */
    public function cancelRemaining(User $actor, int $command, ServiceAccount $account, string $physicalState, ?string $destination): array
    {
        $cancelled = [];
        foreach ($account->items()->get() as $item) {
            $quantity = (string) $item->remaining()->strippedOfTrailingZeros();
            if (! $item->remaining()->isPositive()) {
                continue;
            }
            // One cancellation row per command and item.
            $sent = $this->cancelPortion($actor, $command, $item, $quantity, $physicalState, $destination);
            $cancelled[] = [$item->id, $quantity, $sent['sent']];
        }

        return $cancelled;
    }

    /**
     * Cancels a portion of an item. Food already prepared and still intact («Ainda não usado») returns to the lots it
     * left, in proportion to the cancelled share of each kitchen line; «Já usado» keeps the consumption (PR-06).
     *
     * @return array{sent: string, returned: string}
     */
    private function cancelPortion(User $actor, int $command, ServiceItem $item, string $quantity, string $physicalState, ?string $destination): array
    {
        $returned = BigDecimal::zero();
        $sent = $this->detach($actor, $item, $quantity, function (KitchenTicketLine $line, string $portion) use ($actor, $command, $physicalState, &$returned) {
            $line->cancelled_quantity = (string) BigDecimal::of($line->cancelled_quantity)->plus($portion);
            if ($physicalState === 'not_used') {
                $returned = $returned->plus($this->consumption->reverseShare($actor, $command, 'kitchen_line', $line->consumptionLineId(), $portion, 'Cancelado sem uso'));
            }
        }, cancels: true);
        $item->cancelled_quantity = (string) BigDecimal::of($item->cancelled_quantity)->plus($quantity);
        $item->save();
        DB::table('service_item_cancellations')->insert(['establishment_id' => $actor->establishment_id, 'service_item_id' => $item->id,
            'actor_id' => $actor->id, 'command_id' => $command, 'quantity' => $quantity, 'sent_quantity' => $sent, 'physical_state' => $physicalState,
            'destination' => $destination, 'created_at' => now()]);

        return ['sent' => $sent, 'returned' => (string) $returned];
    }

    /**
     * Takes $quantity of an item out of its unsent part first, then out of kitchen lines (tickets not started first,
     * newest first). Returns the quantity taken from lines; when cancelling, a ticket left with nothing to prepare is cancelled.
     *
     * @param  Closure(KitchenTicketLine, string): void  $apply
     */
    private function detach(User $actor, ServiceItem $item, string $quantity, Closure $apply, bool $cancels): string
    {
        $fromSent = BigDecimal::of($quantity)->minus(BigDecimal::min($item->unsent(), BigDecimal::of($quantity)));
        if (! $fromSent->isPositive()) {
            return '0';
        }
        $order = array_flip(['pending', 'preparing', 'ready', 'delivered']);
        $lines = KitchenTicketLine::where('service_item_id', $item->id)->with('ticket.lines')->get()
            ->filter(fn (KitchenTicketLine $line) => $line->attached()->isPositive())
            ->sortBy([fn ($a, $b) => $order[$a->ticket->state] <=> $order[$b->ticket->state], fn ($a, $b) => $b->id <=> $a->id]);
        $left = $fromSent;
        foreach ($lines as $line) {
            if (! $left->isPositive()) {
                break;
            }
            $portion = BigDecimal::min($left, $line->attached());
            $apply($line, (string) $portion);
            $line->save();
            $left = $left->minus($portion);
            $ticket = $line->ticket->load('lines');
            if ($cancels && $ticket->state !== 'delivered' && $ticket->fullyCancelled()) {
                $ticket->fill(['state' => 'cancelled', 'cancelled_by' => $actor->id, 'cancelled_at' => now()]);
            }
            $this->bump($ticket);
        }
        abort_unless($left->isZero(), 409, 'O envio à cozinha deste item não corresponde ao histórico. Atualize a página.');
        $item->sent_quantity = (string) BigDecimal::of($item->sent_quantity)->minus($fromSent);

        return (string) $fromSent->strippedOfTrailingZeros();
    }

    /** Every change to a ticket's lines or state invalidates what the KDS and the POS showed. */
    private function bump(KitchenTicket $ticket): void
    {
        $ticket->version++;
        $ticket->save();
    }

    /** No sale with open balance or credit, no unresolved payment and no pending refund. */
    public function settled(ServiceAccount $account): bool
    {
        $sales = Sale::where('service_account_id', $account->id)->get();

        return $sales->every(fn (Sale $sale) => $sale->balance() === 0 && $sale->credit() === 0)
            && ! PaymentAttempt::whereIn('sale_id', $sales->pluck('id'))->unresolved()->exists()
            && ! PaymentRefund::whereIn('sale_id', $sales->pluck('id'))->where('state', 'pending')->exists();
    }
}
