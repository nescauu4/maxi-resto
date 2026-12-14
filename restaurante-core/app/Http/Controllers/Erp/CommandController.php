<?php

namespace App\Http\Controllers\Erp;

use App\Actions\Erp\Counts;
use App\Actions\Erp\Purchasing;
use App\Actions\Erp\Stock;
use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Single entry for ERP writes. Decisions taken in the manager's own session re-confirm the password. */
final class CommandController extends Controller
{
    private const REAUTHENTICATE = ['purchase-approve', 'purchase-return', 'purchase-cancel', 'count-resolve'];

    private const MESSAGES = [
        'supplier' => 'Fornecedor guardado.', 'purchase-save' => 'Compra guardada em rascunho.', 'purchase-submit' => 'Compra submetida para aprovação.',
        'purchase-approve' => 'Compra aprovada. O stock só entra na receção.', 'purchase-return' => 'Compra devolvida para revisão.',
        'purchase-reopen' => 'Nova revisão aberta. Exige nova aprovação.', 'purchase-cancel' => 'Compra cancelada.',
        'purchase-receive' => 'Receção confirmada. O stock entrou nos lotes indicados.', 'transfer' => 'Transferência registada.',
        'adjust' => 'Correção aprovada e registada.', 'entry' => 'Entrada registada num lote próprio.', 'shortage-resolve' => 'Falta regularizada.',
        'count-start' => 'Contagem iniciada. O âmbito fica bloqueado até à decisão.', 'count-submit' => 'Contagem submetida para aprovação.',
        'count-resolve' => 'Decisão registada.',
    ];

    public function __invoke(Request $request, string $operation, Purchasing $purchasing, Stock $stock, Counts $counts): mixed
    {
        $operations = [
            'supplier' => [$purchasing, 'supplier'], 'purchase-save' => [$purchasing, 'save'], 'purchase-submit' => [$purchasing, 'submit'],
            'purchase-approve' => [$purchasing, 'approve'], 'purchase-return' => [$purchasing, 'returnToDraft'], 'purchase-reopen' => [$purchasing, 'reopen'],
            'purchase-cancel' => [$purchasing, 'cancel'], 'purchase-receive' => [$purchasing, 'receive'],
            'transfer' => [$stock, 'transfer'], 'adjust' => [$stock, 'adjust'], 'entry' => [$stock, 'entry'], 'shortage-resolve' => [$stock, 'resolveShortage'],
            'count-start' => [$counts, 'start'], 'count-submit' => [$counts, 'submit'], 'count-resolve' => [$counts, 'resolve'],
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
            : self::MESSAGES[$operation];

        $redirect = match ($result['type']) {
            'purchase_order' => redirect()->route('erp.purchases.show', $result['id']),
            'supplier' => redirect()->route('erp.suppliers'),
            'stock_count' => redirect()->route('erp.counts.show', $result['id']),
            default => redirect()->back(),
        };

        return $redirect->with('status', $message);
    }
}
