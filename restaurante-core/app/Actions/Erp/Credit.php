<?php

namespace App\Actions\Erp;

use App\Models\B2bOrder;
use App\Models\Customer;
use App\Models\Sale;
use App\Support\Money;

/**
 * Customer credit exposure (ERP-08, RN-17): open balances of credit sales plus credit orders not yet turned into
 * sales, net of the deposits held for them. Converting an order into a sale replaces the commitment by the balance,
 * never adds both. Callers run inside ExecuteCommand, which serialises writes of the establishment.
 */
final class Credit
{
    public function exposure(Customer $customer): int
    {
        $sales = Sale::where('customer_id', $customer->id)->whereNotNull('credit_due_at')->get()->sum(fn (Sale $sale) => $sale->balance());
        $orders = B2bOrder::where('customer_id', $customer->id)->where('payment_terms', 'credit')->whereIn('state', B2bOrder::OPEN_STATES)
            ->with(['lines', 'receipts'])->get()->sum(fn (B2bOrder $order) => max(0, $order->remainingCents() - $order->availableDeposit()));

        return (int) $sales + (int) $orders;
    }

    /** Re-check the limit inside the transaction, after the change was applied (TS-47). */
    public function assertWithinLimit(Customer $customer, string $operation): void
    {
        $customer = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
        abort_unless($customer->creditEnabled() && $customer->active, 409, 'O crédito de '.$customer->name.' não está autorizado. O gerente define limite e prazo na ficha do cliente.');
        $exposure = $this->exposure($customer);
        abort_if($exposure > $customer->credit_limit_cents, 409, $operation.' recusada: a exposição de crédito ficaria em '.Money::display($exposure)
            .', acima do limite de '.Money::display($customer->credit_limit_cents).'.');
    }
}
