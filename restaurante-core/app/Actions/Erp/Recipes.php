<?php

namespace App\Actions\Erp;

use App\Actions\Pos\ExecuteCommand;
use App\Models\Product;
use App\Models\RecipeComponent;
use App\Models\RecipeVersion;
use App\Models\User;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Recipe versions (ST-03, ERP-06): a draft is edited freely; activating it retires the previous version, which
 * stays in history with everything consumed under it (RN-14). Changing an active recipe means a new version.
 */
final class Recipes
{
    public const MAX_COMPONENTS = 40;

    public function __construct(private ExecuteCommand $commands) {}

    /** Create or edit a draft: yield in the product's unit and ingredients in their own base unit, gross or net with loss. */
    public function save(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'catalog.manage', 'erp.recipe.saved', $data, function () use ($actor, $data) {
            $recipe = filled($data['recipe_id'] ?? null) ? $this->draft($actor, $data) : null;
            $product = $recipe?->product ?? $this->product($actor, $data['product_id'] ?? null);
            if (! $recipe) {
                abort_if(RecipeVersion::where('product_id', $product->id)->where('state', 'draft')->exists(), 409, 'Já existe um rascunho de receita para '.$product->name.'. Continue esse rascunho.');
            }
            $valid = Validator::make($data, ['notes' => ['nullable', 'string', 'max:500'], 'components' => ['required', 'array', 'min:1', 'max:'.self::MAX_COMPONENTS]],
                ['components.required' => 'Indique pelo menos um ingrediente.'])->validate();
            $yield = $this->amount($data['yield_quantity'] ?? null, 'yield_quantity');
            $components = $this->components($actor, $product, $valid['components']);
            $before = $recipe ? ['yield_quantity' => $recipe->yield_quantity, 'components' => $recipe->components->map->only(['product_id', 'quantity', 'basis', 'loss_rate'])->all()] : null;
            if (! $recipe) {
                $recipe = RecipeVersion::create(['establishment_id' => $actor->establishment_id, 'product_id' => $product->id,
                    'number' => (int) RecipeVersion::where('product_id', $product->id)->max('number') + 1, 'yield_quantity' => $yield,
                    'state' => 'draft', 'version' => 1, 'notes' => $valid['notes'] ?? null, 'created_by' => $actor->id]);
            } else {
                $recipe->update(['yield_quantity' => $yield, 'notes' => $valid['notes'] ?? null, 'version' => $recipe->version + 1]);
                $recipe->components()->delete();
            }
            foreach ($components as $component) {
                RecipeComponent::create($component + ['establishment_id' => $actor->establishment_id, 'recipe_version_id' => $recipe->id]);
            }

            return ['type' => 'recipe_version', 'id' => $recipe->id, 'product_id' => $product->id, 'number' => $recipe->number,
                'yield_quantity' => $yield, 'components' => $components, 'before' => $before];
        });
    }

    /** Put a draft in force. The previous version is retired, never edited. */
    public function activate(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'catalog.manage', 'erp.recipe.activated', $data, function () use ($actor, $data) {
            $recipe = $this->draft($actor, $data);
            $product = $recipe->product;
            abort_if($recipe->components->isEmpty(), 409, 'A receita não tem ingredientes.');
            abort_if(! $product->stock_tracked && ! $product->stock_location_id, 409, 'Defina no catálogo o local de onde '.$product->name.' consome ingredientes antes de ativar a receita.');
            foreach ($recipe->components as $component) {
                $this->assertNoCycle($product, $component->product);
            }
            $previous = RecipeVersion::where('product_id', $product->id)->where('state', 'active')->lockForUpdate()->first();
            $previous?->update(['state' => 'retired', 'retired_at' => now(), 'version' => $previous->version + 1]);
            $recipe->update(['state' => 'active', 'activated_by' => $actor->id, 'activated_at' => now(), 'version' => $recipe->version + 1]);

            return ['type' => 'recipe_version', 'id' => $recipe->id, 'product_id' => $product->id, 'number' => $recipe->number, 'retired_id' => $previous?->id];
        });
    }

    /** New draft copied from a version in force or retired, to change what the product consumes from now on. */
    public function copy(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'catalog.manage', 'erp.recipe.copied', $data, function () use ($actor, $data) {
            $source = RecipeVersion::where('establishment_id', $actor->establishment_id)->with('components')->findOrFail(is_numeric($data['recipe_id'] ?? null) ? (int) $data['recipe_id'] : 0);
            abort_if($source->state === 'draft', 409, 'Este rascunho ainda pode ser editado diretamente.');
            abort_if(RecipeVersion::where('product_id', $source->product_id)->where('state', 'draft')->exists(), 409, 'Já existe um rascunho de receita para este produto.');
            $recipe = RecipeVersion::create(['establishment_id' => $actor->establishment_id, 'product_id' => $source->product_id,
                'number' => (int) RecipeVersion::where('product_id', $source->product_id)->max('number') + 1, 'yield_quantity' => $source->yield_quantity,
                'state' => 'draft', 'version' => 1, 'notes' => $source->notes, 'created_by' => $actor->id]);
            foreach ($source->components as $component) {
                RecipeComponent::create($component->only(['establishment_id', 'product_id', 'quantity', 'basis', 'loss_rate']) + ['recipe_version_id' => $recipe->id]);
            }

            return ['type' => 'recipe_version', 'id' => $recipe->id, 'product_id' => $source->product_id, 'number' => $recipe->number, 'from' => $source->id];
        });
    }

    /** A draft was never used, so it can be thrown away. */
    public function discard(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'catalog.manage', 'erp.recipe.discarded', $data, function () use ($actor, $data) {
            $recipe = $this->draft($actor, $data);
            $snapshot = ['product_id' => $recipe->product_id, 'number' => $recipe->number, 'components' => $recipe->components->map->only(['product_id', 'quantity'])->all()];
            $recipe->components()->delete();
            $recipe->delete();

            return ['type' => 'recipe_product', 'id' => $snapshot['product_id'], 'discarded' => $snapshot];
        });
    }

    private function draft(User $actor, array $data): RecipeVersion
    {
        $recipe = RecipeVersion::where('establishment_id', $actor->establishment_id)->with(['product', 'components.product'])->lockForUpdate()
            ->findOrFail(is_numeric($data['recipe_id'] ?? null) ? (int) $data['recipe_id'] : 0);
        ExecuteCommand::version($recipe, $data);
        abort_unless($recipe->state === 'draft', 409, 'Uma receita em vigor ou substituída não se altera. Crie uma nova versão.');

        return $recipe;
    }

    private function product(User $actor, mixed $id): Product
    {
        $product = Product::where('establishment_id', $actor->establishment_id)->find(is_numeric($id) ? (int) $id : 0);
        if (! $product) {
            throw ValidationException::withMessages(['product_id' => 'Escolha o produto da receita.']);
        }

        return $product;
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<array{product_id: int, quantity: string, basis: string, loss_rate: string}>
     */
    private function components(User $actor, Product $product, array $rows): array
    {
        $components = [];
        foreach (array_values($rows) as $index => $row) {
            $field = 'components.'.$index;
            if (! is_array($row) || blank($row['product_id'] ?? null)) {
                continue;
            }
            $ingredient = Product::where('establishment_id', $actor->establishment_id)->where('stock_tracked', true)->find(is_numeric($row['product_id']) ? (int) $row['product_id'] : 0);
            if (! $ingredient) {
                throw ValidationException::withMessages([$field.'.product_id' => 'Os ingredientes têm de ser produtos com controlo de stock.']);
            }
            if ($ingredient->id === $product->id || isset($components[$ingredient->id])) {
                throw ValidationException::withMessages([$field.'.product_id' => $ingredient->id === $product->id ? 'Um produto não entra na sua própria receita.' : 'Cada ingrediente aparece uma só vez.']);
            }
            $this->assertNoCycle($product, $ingredient);
            Validator::make($row, ['basis' => ['required', Rule::in(['gross', 'net'])]], [], ['basis' => 'base'])->validate();
            $loss = '0.000000';
            if ($row['basis'] === 'net') {
                $percent = BigDecimal::of(Money::decimal(str_replace(',', '.', trim((string) ($row['loss_percent'] ?? '0'))) ?: '0', $field.'.loss_percent', 4, 7));
                if ($percent->isGreaterThanOrEqualTo(100)) {
                    throw ValidationException::withMessages([$field.'.loss_percent' => 'A perda tem de ser inferior a 100%.']);
                }
                $loss = (string) $percent->dividedBy(100, 6);
            }
            $components[$ingredient->id] = ['product_id' => $ingredient->id, 'quantity' => $this->amount($row['quantity'] ?? null, $field.'.quantity'),
                'basis' => $row['basis'], 'loss_rate' => $loss];
        }
        if ($components === []) {
            throw ValidationException::withMessages(['components' => 'Indique pelo menos um ingrediente.']);
        }

        return array_values($components);
    }

    private function amount(mixed $value, string $field): string
    {
        $amount = Money::decimal(is_string($value) ? str_replace(',', '.', trim($value)) : $value, $field, 6, 9);
        if (! BigDecimal::of($amount)->isPositive()) {
            throw ValidationException::withMessages([$field => 'Indique uma quantidade positiva.']);
        }

        return $amount;
    }

    /** An ingredient made from the product itself (directly or through other recipes) would never resolve. */
    private function assertNoCycle(Product $product, Product $ingredient, int $depth = 0): void
    {
        abort_if($depth > 10, 409, 'Receitas encadeadas em demasiados níveis.');
        $recipe = RecipeVersion::where('product_id', $ingredient->id)->where('state', 'active')->with('components.product')->first();
        foreach ($recipe?->components ?? [] as $component) {
            abort_if($component->product_id === $product->id, 409, $ingredient->name.' já é feito com '.$product->name.': a receita ficaria circular.');
            $this->assertNoCycle($product, $component->product, $depth + 1);
        }
    }
}
