<?php

namespace App\Actions\Pos;

use App\Actions\Erp\Consumption;
use App\Models\PosOrder;
use App\Models\PosOrderLine;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\User;
use App\Support\Money;
use App\Support\PosTerminal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class Orders
{
    public function __construct(private ExecuteCommand $commands, private CashRegister $cash, private ManagerApproval $approval, private Consumption $consumption) {}

    public function create(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.order.created', $data, function () use ($actor, $terminal) {
            $session = $this->cash->active($actor, $terminal);
            $order = PosOrder::create(['establishment_id' => $actor->establishment_id, 'cash_session_id' => $session->id,
                'operator_id' => $actor->id, 'state' => 'draft', 'version' => 1]);

            return ['type' => 'pos_order', 'id' => $order->id];
        });
    }

    private function draft(User $actor, PosTerminal $terminal, array $data): PosOrder
    {
        $session = $this->cash->active($actor, $terminal);
        $order = PosOrder::where('establishment_id', $actor->establishment_id)->where('cash_session_id', $session->id)
            ->where('operator_id', $actor->id)->findOrFail($data['order_id'] ?? 0);
        ExecuteCommand::version($order, $data);
        abort_unless($order->state === 'draft', 409, 'O pedido já foi confirmado. Consulte a venda associada.');

        return $order;
    }

    public function line(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.order.line', $data, function () use ($actor, $terminal, $data) {
            $order = $this->draft($actor, $terminal, $data);
            Validator::make($data, ['product_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:300']])->validate();
            $product = $this->product($actor, (int) $data['product_id']);
            $line = ! empty($data['line_id']) ? $order->lines()->findOrFail($data['line_id']) : new PosOrderLine;
            $before = $line->exists ? $line->only(['product_id', 'quantity', 'unit_price', 'total_cents', 'note']) : [];
            abort_if($line->exists && $line->product_id !== $product->id, 409);
            abort_if(! $line->exists && $order->lines()->count() >= 100, 422, 'Limite de 100 linhas por pedido neste ensaio.');
            $quantity = self::quantity($product->base_unit, $data['quantity'] ?? null);
            $line->fill($this->snapshot($product, $quantity) + ['establishment_id' => $actor->establishment_id,
                'pos_order_id' => $order->id, 'product_id' => $product->id, 'note' => $data['note'] ?? null]);
            $line->save();
            $invalidated = $this->revise($order);

            return ['type' => 'pos_order', 'id' => $order->id, 'discount_invalidated' => $invalidated, 'before' => $before, 'version' => $order->version, 'line_id' => $line->id, 'quantity' => $line->quantity, 'unit_price' => $line->unit_price, 'total_cents' => $line->total_cents];
        });
    }

    public function remove(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.order.removed', $data, function () use ($actor, $terminal, $data) {
            $order = $this->draft($actor, $terminal, $data);
            $line = $order->lines()->findOrFail($data['line_id'] ?? 0);
            $snapshot = $line->only(['product_id', 'quantity', 'name']);
            $line->delete();
            $invalidated = $this->revise($order);

            return ['type' => 'pos_order', 'id' => $order->id, 'discount_invalidated' => $invalidated, 'removed' => $snapshot];
        });
    }

    public function refresh(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.order.refreshed', $data, function () use ($actor, $terminal, $data) {
            $order = $this->draft($actor, $terminal, $data);
            foreach ($order->lines as $line) {
                $product = $this->product($actor, $line->product_id);
                $line->update($this->snapshot($product, $line->quantity));
            }
            $invalidated = $this->revise($order);

            return ['type' => 'pos_order', 'id' => $order->id, 'discount_invalidated' => $invalidated, 'version' => $order->version];
        });
    }

    public function confirm(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'sales.confirm', 'pos.sale.confirmed', $data, function (int $command) use ($actor, $terminal, $data) {
            // A distinct retry key still cannot sell the same order twice.
            $existing = Sale::where('establishment_id', $actor->establishment_id)->where('pos_order_id', $data['order_id'] ?? 0)->first();
            if ($existing) {
                $this->cash->active($actor, $terminal);
                abort_unless($existing->operator_id === $actor->id, 403);

                return ['type' => 'sale', 'id' => $existing->id, 'total_cents' => $existing->total_cents];
            }
            $order = $this->draft($actor, $terminal, $data);
            abort_if($order->lines->isEmpty(), 422, 'Adicione pelo menos um produto.');
            $total = 0;
            foreach ($order->lines as $line) {
                $product = $this->product($actor, $line->product_id);
                $snapshot = $this->snapshot($product, $line->quantity);
                abort_unless($snapshot['price_version'] === $line->price_version && $snapshot['product_version'] === $line->product_version, 409, 'O catálogo mudou. Atualize os preços do pedido e reveja o total antes de confirmar.');
                $total += $snapshot['total_cents'];
                abort_if($total > Money::MAX_CENTS, 422, 'O total excede o limite de ensaio.');
            }
            if ($order->discount_cents > 0) {
                $approval = DB::table('pos_approvals')->where('command_id', $order->discount_command_id)->first();
                $approver = $approval ? User::find($approval->approver_id) : null;
                abort_unless($approver && ! $approver->must_change_password && $approver->hasPermission('prices.change', $actor->establishment_id), 403, 'Reautorize o desconto: o aprovador já não tem acesso válido.');
            }
            $discounts = Money::allocate($order->discount_cents, $order->lines->pluck('total_cents', 'id')->all());
            $sale = Sale::create(['establishment_id' => $actor->establishment_id, 'pos_order_id' => $order->id,
                'cash_session_id' => $order->cash_session_id, 'operator_id' => $actor->id, 'total_cents' => $total - $order->discount_cents,
                'discount_cents' => $order->discount_cents, 'paid_cents' => 0, 'version' => 1, 'confirmed_at' => now()]);
            foreach ($order->lines as $line) {
                SaleLine::create($line->only(['establishment_id', 'product_id', 'name', 'unit', 'quantity', 'unit_price', 'price_version'])
                    + ['sale_id' => $sale->id, 'pos_order_line_id' => $line->id, 'gross_cents' => $line->total_cents,
                        'discount_cents' => $discounts[$line->id], 'total_cents' => $line->total_cents - $discounts[$line->id]]);
            }
            $order->update(['state' => 'confirmed', 'version' => $order->version + 1]);
            $stock = $this->stock($actor, $command, $order, $data);

            return ['type' => 'sale', 'id' => $sale->id, 'total_cents' => $sale->total_cents, 'discount_cents' => $sale->discount_cents,
                'stock_cost_cents' => $stock['cost_cents'] ?? 0];
        });
    }

    public function discount(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.order.discounted', $data, function (int $command) use ($actor, $terminal, $data) {
            $order = $this->draft($actor, $terminal, $data);
            abort_if($order->lines->isEmpty(), 422, 'Adicione produtos antes de aplicar o desconto.');
            Validator::make($data, ['discount_kind' => ['required', 'in:amount,percent']])->validate();
            $gross = (int) $order->lines->sum('total_cents');
            if ($data['discount_kind'] === 'percent') {
                $percent = Money::decimal($data['discount_value'] ?? null, 'discount_value', 2, 3);
                abort_if(BigDecimal::of($percent)->isGreaterThan(100), 422, 'A percentagem não pode exceder 100.');
                $discount = BigDecimal::of($gross)->multipliedBy($percent)->dividedBy(100, 0, RoundingMode::HalfUp)->toInt();
            } else {
                $discount = Money::cents($data['discount_value'] ?? null, 'discount_value');
            }
            abort_if($discount > $gross, 422, 'O desconto não pode exceder o total.');
            $this->approval->consume($actor, $command, 'discount', ['order_id' => $order->id, 'version' => $order->version,
                'gross_cents' => $gross, 'discount_cents' => $discount, 'net_cents' => $gross - $discount,
                'lines' => $order->lines->map->only(['id', 'product_id', 'quantity', 'price_version', 'total_cents'])->all()], $data, 'prices.change');
            $before = $order->discount_cents;
            $order->update(['discount_cents' => $discount, 'discount_command_id' => $command, 'version' => $order->version + 1]);

            return ['type' => 'pos_order', 'id' => $order->id, 'discount_cents' => $discount, 'before' => ['discount_cents' => $before], 'total_cents' => $gross - $discount];
        });
    }

    /**
     * A counter sale is prepared and handed over at once: recipe ingredients are consumed and stock products leave now.
     *
     * @return ?array{cost_cents: int, provisional: bool, issues: list<int>}
     */
    private function stock(User $actor, int $command, PosOrder $order, array $data): ?array
    {
        if (! Consumption::active($actor)) {
            return null;
        }
        $needs = [];
        foreach ($order->lines()->with('product')->get() as $line) {
            array_push($needs, ...$this->consumption->needs($line->product, (string) $line->quantity, 'pos_order_line', $line->id, 'counter'));
        }

        return $this->consumption->issue($actor, $command, $needs, $data, 'Venda de balcão #'.$order->id);
    }

    private function revise(PosOrder $order): bool
    {
        $invalidated = $order->discount_command_id !== null;
        $order->update(['discount_cents' => 0, 'discount_command_id' => null, 'version' => $order->version + 1]);

        return $invalidated;
    }

    /** Validated positive quantity with six decimals; products sold by unit require whole quantities. */
    public static function quantity(string $unit, mixed $value, string $field = 'quantity'): string
    {
        $quantity = Money::decimal($value, $field, 6, 6);
        if (BigDecimal::of($quantity)->isZero()) {
            throw ValidationException::withMessages([$field => 'Indique uma quantidade positiva. Produtos por unidade exigem quantidade inteira.']);
        }
        if ($unit === 'un' && trim(explode('.', $quantity)[1], '0') !== '') {
            throw ValidationException::withMessages([$field => 'Produtos por unidade exigem quantidade inteira.']);
        }

        return $quantity;
    }

    public function product(User $actor, int $id): Product
    {
        $product = Product::where('establishment_id', $actor->establishment_id)->findOrFail($id);
        abort_unless($product->active && $product->pos_enabled && $product->category->active, 409, 'Produto indisponível para o POS.');

        return $product;
    }

    /** Catalogue snapshot (name, unit, current price and versions) for a quantity of a product. */
    public function snapshot(Product $product, string $quantity): array
    {
        $price = Catalog::currentPrice($product);
        abort_unless($price, 409, 'O produto ainda não tem preço em vigor.');

        return ['name' => $product->name, 'unit' => $product->base_unit, 'quantity' => $quantity,
            'unit_price' => $price->unit_price, 'price_version' => $price->version,
            'product_version' => $product->version, 'total_cents' => Money::line($quantity, $price->unit_price)];
    }
}
