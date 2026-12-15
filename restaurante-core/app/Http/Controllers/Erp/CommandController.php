<?php

namespace App\Http\Controllers\Erp;

use App\Actions\Erp\B2b;
use App\Actions\Erp\Counts;
use App\Actions\Erp\Customers;
use App\Actions\Erp\Finance;
use App\Actions\Erp\Production;
use App\Actions\Erp\Purchasing;
use App\Actions\Erp\Recipes;
use App\Actions\Erp\Reconciliation;
use App\Actions\Erp\Stock;
use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Single entry for ERP writes. Decisions taken in the manager's own session re-confirm the password. */
final class CommandController extends Controller
{
    private const REAUTHENTICATE = ['purchase-approve', 'purchase-return', 'purchase-cancel', 'count-resolve', 'stock-activate', 'customer-credit', 'expense-approve', 'expense-reject', 'obligation-cancel'];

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
        'customer' => 'Cliente guardado.', 'customer-credit' => 'Condições de crédito registadas.',
        'quotation-save' => 'Cotação guardada em rascunho.', 'quotation-issue' => 'Cotação emitida. Só pode ser aceite até à validade.',
        'quotation-revise' => 'Nova versão da cotação em rascunho.', 'quotation-reject' => 'Cotação rejeitada.',
        'quotation-accept' => 'Cotação aceite: encomenda criada.', 'b2b-produce' => 'Ordem de produção criada para o que falta.',
        'b2b-cancel' => 'Remanescente da encomenda cancelado.',
        'expense-save' => 'Despesa registada. Aguarda aprovação do gerente; nada foi pago.', 'expense-approve' => 'Despesa aprovada. Aprovar não paga: o pagamento regista-se à parte.',
        'expense-reject' => 'Despesa rejeitada.', 'obligation-cancel' => 'Obrigação cancelada.', 'invoice-register' => 'Conta a pagar ao fornecedor registada.',
        'obligation-pay' => 'Pagamento registado.', 'obligation-payment-void' => 'Pagamento anulado. O saldo voltou a ficar por pagar.',
        'reconciliation-record' => 'Linha do extrato registada.', 'reconciliation-resolve' => 'Caso de reconciliação resolvido.',
    ];

    public function __invoke(Request $request, string $operation, Purchasing $purchasing, Stock $stock, Counts $counts, Recipes $recipes, Production $production, Customers $customers, B2b $b2b, Finance $finance, Reconciliation $reconciliation): mixed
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
            'customer' => [$customers, 'save'], 'customer-credit' => [$customers, 'credit'],
            'quotation-save' => [$b2b, 'saveQuotation'], 'quotation-issue' => [$b2b, 'issue'], 'quotation-revise' => [$b2b, 'revise'],
            'quotation-reject' => [$b2b, 'reject'], 'quotation-accept' => [$b2b, 'accept'], 'b2b-produce' => [$b2b, 'produce'], 'b2b-cancel' => [$b2b, 'cancelRemaining'],
            'expense-save' => [$finance, 'saveExpense'], 'expense-approve' => [$finance, 'approve'], 'expense-reject' => [$finance, 'reject'],
            'obligation-cancel' => [$finance, 'cancel'], 'invoice-register' => [$finance, 'registerInvoice'], 'obligation-pay' => [$finance, 'pay'],
            'obligation-payment-void' => [$finance, 'voidPayment'],
            'reconciliation-record' => [$reconciliation, 'record'], 'reconciliation-resolve' => [$reconciliation, 'resolve'],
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
            : ($operation === 'reconciliation-record' ? self::reconciliationMessage($result) : null)
            ?? ($operation === 'recipe-activate' && empty($result['retired_id']) ? 'Receita em vigor.' : self::MESSAGES[$operation]);

        $redirect = match ($result['type']) {
            'purchase_order' => redirect()->route('erp.purchases.show', $result['id']),
            'supplier' => redirect()->route('erp.suppliers'),
            'stock_count' => redirect()->route('erp.counts.show', $result['id']),
            'recipe_version' => redirect()->route('erp.recipes.show', $result['product_id']),
            'recipe_product' => redirect()->route('erp.recipes.show', $result['id']),
            'production_order' => redirect()->route('erp.production.show', $result['id']),
            'customer' => redirect()->route('erp.customers.show', $result['id']),
            'quotation' => redirect()->route('erp.quotations.show', $result['id']),
            'b2b_order' => redirect()->route('erp.orders.show', $result['id']),
            'obligation' => redirect()->route('erp.payables.show', $result['id']),
            'reconciliation' => redirect()->route('erp.reconciliation'),
            default => redirect()->back(),
        };

        return $redirect->with('status', $message);
    }

    /** @param  array<string, mixed>  $result */
    private static function reconciliationMessage(array $result): string
    {
        return match ($result['status']) {
            'matched' => 'Corresponde ao recebimento registado'.($result['match_state'] === 'pending' ? ', que ainda está pendente: confirme-o no caixa.' : '.'),
            'divergent' => 'Valor divergente do registado no caixa. Fica como caso aberto para o gerente resolver.',
            default => 'Não há recebimento com esta referência. Fica como caso aberto («recebido sem registo»).',
        };
    }
}
