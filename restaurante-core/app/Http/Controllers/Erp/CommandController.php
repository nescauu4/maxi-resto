<?php

namespace App\Http\Controllers\Erp;

use App\Actions\Erp\Counts;
use App\Actions\Erp\Production;
use App\Actions\Erp\Purchasing;
use App\Actions\Erp\Recipes;
use App\Actions\Erp\Stock;
use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Single entry for ERP writes. Decisions taken in the manager's own session re-confirm the password. */
final class CommandController extends Controller
{
    private const REAUTHENTICATE = ['purchase-approve', 'purchase-return', 'purchase-cancel', 'count-resolve', 'stock-activate'];

    private const MESSAGES = [
        'supplier' => 'Fornecedor guardado.', 'purchase-save' => 'Compra guardada em rascunho.', 'purchase-submit' => 'Compra submetida para aprovação.',
        'purchase-approve' => 'Compra aprovada. O stock só entra na receção.', 'purchase-return' => 'Compra devolvida para revisão.',
        'purchase-reopen' => 'Nova revisão aberta. Exige nova aprovação.', 'purchase-cancel' => 'Compra cancelada.',
        'purchase-receive' => 'Receção confirmada. O stock entrou nos lotes indicados.', 'transfer' => 'Transferência registada.',
        'adjust' => 'Correção aprovada e registada.', 'entry' => 'Entrada registada num lote próprio.', 'shortage-resolve' => 'Falta regularizada.',
        'count-start' => 'Contagem iniciada. O âmbito fica bloqueado até à decisão.', 'count-submit' => 'Contagem submetida para aprovação.',
        'count-resolve' => 'Decisão registada.', 'stock-activate' => 'Stock automático ativo a partir de agora. Operações anteriores não são descontadas.',
        'recipe-save' => 'Rascunho da receita guardado.', 'recipe-activate' => 'Receita em vigor. A versão anterior fica no histórico.',
        'recipe-copy' => 'Nova versão em rascunho criada a partir da receita escolhida.', 'recipe-discard' => 'Rascunho descartado.',
        'production-plan' => 'Ordem de produção planeada. Nada saiu do stock.', 'production-confirm' => 'Parcela confirmada: os ingredientes saíram do stock.',
        'production-complete' => 'Parcela concluída.', 'production-close' => 'Ordem de produção encerrada.',
    ];

    public function __invoke(Request $request, string $operation, Purchasing $purchasing, Stock $stock, Counts $counts, Recipes $recipes, Production $production): mixed
    {
        $operations = [
            'supplier' => [$purchasing, 'supplier'], 'purchase-save' => [$purchasing, 'save'], 'purchase-submit' => [$purchasing, 'submit'],
            'purchase-approve' => [$purchasing, 'approve'], 'purchase-return' => [$purchasing, 'returnToDraft'], 'purchase-reopen' => [$purchasing, 'reopen'],
            'purchase-cancel' => [$purchasing, 'cancel'], 'purchase-receive' => [$purchasing, 'receive'],
            'transfer' => [$stock, 'transfer'], 'adjust' => [$stock, 'adjust'], 'entry' => [$stock, 'entry'], 'shortage-resolve' => [$stock, 'resolveShortage'],
            'count-start' => [$counts, 'start'], 'count-submit' => [$counts, 'submit'], 'count-resolve' => [$counts, 'resolve'],
            'stock-activate' => [$stock, 'activate'],
            'recipe-save' => [$recipes, 'save'], 'recipe-activate' => [$recipes, 'activate'], 'recipe-copy' => [$recipes, 'copy'], 'recipe-discard' => [$recipes, 'discard'],
            'production-plan' => [$production, 'plan'], 'production-confirm' => [$production, 'confirm'],
            'production-complete' => [$production, 'complete'], 'production-close' => [$production, 'close'],
        ];
        abort_unless(isset($operations[$operation]), 404);
        if (in_array($operation, self::REAUTHENTICATE, true)) {
            $request->validate(['current_password' => ['required', 'current_password']]);
        }
        try {
            $result = $operations[$operation]($request->user(), $request->except(['_token', '_method', 'current_password']));
        } catch (ValidationException|HttpException $e) {
            Audit::record($request->user(), 'erp.operation.denied', context: ['source' => $operation, 'reason' => 'Operação recusada sem efeitos.']);
            throw $e;
        }
        if ($request->expectsJson()) {
            return response()->json($result);
        }
        $message = ! empty($result['divergent'])
            ? 'Divergência registada: a entrega não corresponde à compra aprovada. Nada entrou no stock. Contacte o fornecedor e repita a conferência com a entrega completa, ou reabra/cancele a compra.'
            : ($operation === 'recipe-activate' && empty($result['retired_id']) ? 'Receita em vigor.' : self::MESSAGES[$operation]);

        $redirect = match ($result['type']) {
            'purchase_order' => redirect()->route('erp.purchases.show', $result['id']),
            'supplier' => redirect()->route('erp.suppliers'),
            'stock_count' => redirect()->route('erp.counts.show', $result['id']),
            'recipe_version' => redirect()->route('erp.recipes.show', $result['product_id']),
            'recipe_product' => redirect()->route('erp.recipes.show', $result['id']),
            'production_order' => redirect()->route('erp.production.show', $result['id']),
            default => redirect()->back(),
        };

        return $redirect->with('status', $message);
    }
}
