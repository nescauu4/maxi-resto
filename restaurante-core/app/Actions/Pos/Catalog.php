<?php

namespace App\Actions\Pos;

use App\Models\Category;
use App\Models\PosOrderLine;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\PurchaseLine;
use App\Models\ReceivingAccount;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class Catalog
{
    public function __construct(private ExecuteCommand $commands) {}

    public function category(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'catalog.manage', 'pos.category.created', $data, function () use ($actor, $data) {
            $data['code'] = Str::upper(trim($data['code'] ?? ''));
            $valid = Validator::make($data, [
                'code' => ['required', 'regex:/^[A-Z0-9_-]{1,40}$/', Rule::unique('categories', 'code')->where('establishment_id', $actor->establishment_id)],
                'name' => ['required', 'string', 'max:120'],
                'station' => ['sometimes', 'required', Rule::in(array_keys(Category::STATIONS))],
            ])->validate();
            $record = Category::create($valid + ['establishment_id' => $actor->establishment_id, 'active' => true]);

            return ['type' => 'category', 'id' => $record->id, 'name' => $record->name, 'station' => $record->station ?? 'kitchen'];
        });
    }

    /** Where each category is prepared (DEC-027). Orders already sent keep the station they were sent with. */
    public function stations(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'catalog.manage', 'pos.category.stations', $data, function () use ($actor, $data) {
            $valid = Validator::make($data, ['stations' => ['required', 'array'], 'stations.*' => ['required', Rule::in(array_keys(Category::STATIONS))]])->validate();
            $changed = [];
            foreach (Category::where('establishment_id', $actor->establishment_id)->findOrFail(array_keys($valid['stations'])) as $category) {
                if ($category->station !== $valid['stations'][$category->id]) {
                    $changed[] = [$category->id, $category->name.': '.Category::STATIONS[$category->station], $category->name.': '.Category::STATIONS[$valid['stations'][$category->id]]];
                    $category->update(['station' => $valid['stations'][$category->id]]);
                }
            }
            if ($changed === []) {
                throw ValidationException::withMessages(['stations' => 'Não mudou nenhuma categoria.']);
            }

            return ['type' => 'category', 'id' => $changed[0][0], 'before' => ['station' => implode(' · ', array_column($changed, 1))], 'station' => implode(' · ', array_column($changed, 2))];
        });
    }

    public function product(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'catalog.manage', 'pos.product.saved', $data, function () use ($actor, $data) {
            $record = isset($data['id']) ? Product::where('establishment_id', $actor->establishment_id)->findOrFail($data['id']) : new Product;
            $before = $record->exists ? $record->only(['code', 'name', 'category_id', 'base_unit', 'active', 'pos_enabled', 'stock_tracked', 'lot_tracked', 'expiry_required', 'stock_location_id', 'tax_rate_id', 'version']) : [];
            if ($record->exists) {
                ExecuteCommand::version($record, $data);
            }
            $data['code'] = Str::upper(trim($data['code'] ?? ''));
            $valid = Validator::make($data, [
                'code' => ['required', 'regex:/^[A-Z0-9_-]{1,40}$/', Rule::unique('products', 'code')->where('establishment_id', $actor->establishment_id)->ignore($record->id)],
                'name' => ['required', 'string', 'max:160'],
                'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('establishment_id', $actor->establishment_id)->where('active', true)],
                'base_unit' => ['required', Rule::in(['un', 'kg', 'L'])],
                'active' => ['required', 'boolean'], 'pos_enabled' => ['required', 'boolean'],
                'stock_tracked' => ['sometimes', 'boolean'], 'lot_tracked' => ['sometimes', 'boolean'], 'expiry_required' => ['sometimes', 'boolean'],
                'stock_location_id' => ['sometimes', 'nullable', 'integer', Rule::exists('stock_locations', 'id')->where('establishment_id', $actor->establishment_id)->where('active', true)],
                'tax_rate_id' => ['sometimes', 'nullable', 'integer', Rule::exists('tax_rates', 'id')->where('establishment_id', $actor->establishment_id)->where('active', true)],
                'reason' => ['required', 'string', 'min:5', 'max:500'],
            ])->validate();
            // Historical quantities retain their unit. Reclassifying a used product needs a new code.
            abort_if($record->exists && $record->base_unit !== $valid['base_unit']
                && PosOrderLine::where('product_id', $record->id)->exists(), 409, 'Este produto já foi usado. Crie um novo código para outra unidade.');
            $valid += ['stock_tracked' => $record->stock_tracked ?? false, 'lot_tracked' => $record->lot_tracked ?? false, 'expiry_required' => $record->expiry_required ?? false];
            if ($valid['lot_tracked'] && ! $valid['stock_tracked'] || $valid['expiry_required'] && ! $valid['lot_tracked']) {
                throw ValidationException::withMessages(['lot_tracked' => 'Lote exige controlo de stock e validade exige lote.']);
            }
            // Stock history keeps its unit and lot rules: once a product has movements those settings are fixed.
            $stockChanged = $record->exists && ($record->base_unit !== $valid['base_unit'] || (bool) $record->stock_tracked !== (bool) $valid['stock_tracked']
                || (bool) $record->lot_tracked !== (bool) $valid['lot_tracked'] || (bool) $record->expiry_required !== (bool) $valid['expiry_required']);
            abort_if($stockChanged && (StockMovement::where('product_id', $record->id)->exists() || PurchaseLine::where('product_id', $record->id)->exists()), 409,
                'Este produto já tem compras ou movimentos de stock. A unidade e as regras de stock e lote não podem mudar.');
            unset($valid['reason']);
            $record->fill($valid);
            $record->establishment_id = $actor->establishment_id;
            $record->version = $record->exists ? $record->version + 1 : 1;
            $record->save();

            return ['type' => 'product', 'id' => $record->id, 'before' => $before, 'tax_rate_id' => $record->tax_rate_id, 'name' => $record->name, 'code' => $record->code, 'category_id' => $record->category_id, 'base_unit' => $record->base_unit, 'active' => (bool) $record->active, 'pos_enabled' => (bool) $record->pos_enabled, 'stock_tracked' => $record->stock_tracked, 'lot_tracked' => $record->lot_tracked, 'expiry_required' => $record->expiry_required, 'stock_location_id' => $record->stock_location_id, 'version' => $record->version, 'reason' => $data['reason']];
        });
    }

    public function price(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'prices.change', 'pos.price.changed', $data, function () use ($actor, $data) {
            $product = Product::where('establishment_id', $actor->establishment_id)->findOrFail($data['id'] ?? 0);
            ExecuteCommand::version($product, $data);
            Validator::make($data, ['reason' => ['required', 'string', 'min:5', 'max:500']])->validate();
            $price = Money::decimal($data['unit_price'] ?? null, 'unit_price', 6, 6);
            $latest = $product->prices()->orderByDesc('version')->first();
            $instant = now()->startOfSecond();
            abort_if($latest && $latest->valid_from->gte($instant), 409, 'Aguarde um instante e reveja o preço antes de alterar novamente.');
            $product->prices()->whereNull('valid_to')->update(['valid_to' => $instant]);
            $record = ProductPrice::create([
                'establishment_id' => $actor->establishment_id, 'product_id' => $product->id,
                'version' => ($latest?->version ?? 0) + 1, 'unit_price' => $price, 'currency' => 'MZN', 'valid_from' => $instant,
            ]);
            $product->increment('version');

            return ['type' => 'product', 'id' => $product->id, 'before' => $latest?->only(['unit_price', 'version']) ?? [], 'unit_price' => $price, 'price_version' => $record->version, 'reason' => $data['reason']];
        });
    }

    public function account(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'payments.reconcile', 'pos.account.created', $data, function () use ($actor, $data) {
            $data['code'] = Str::upper(trim($data['code'] ?? ''));
            $valid = Validator::make($data, [
                'code' => ['required', 'regex:/^[A-Z0-9_-]{1,40}$/', Rule::unique('receiving_accounts', 'code')->where('establishment_id', $actor->establishment_id)],
                'method' => ['required', Rule::in(['mpesa', 'emola', 'card'])], 'name' => ['required', 'string', 'max:120'],
            ])->validate();
            $account = ReceivingAccount::create($valid + ['establishment_id' => $actor->establishment_id]);

            return ['type' => 'receiving_account', 'id' => $account->id, 'name' => $account->name, 'method' => $account->method];
        });
    }

    public static function currentPrice(Product $product): ?ProductPrice
    {
        return $product->prices()->where('valid_from', '<=', now())->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>', now()))->orderByDesc('version')->first();
    }
}
