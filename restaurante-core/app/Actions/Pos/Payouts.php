<?php

namespace App\Actions\Pos;

use App\Actions\Erp\Finance;
use App\Models\B2bOrder;
use App\Models\CustomerReceipt;
use App\Models\CustomerRefund;
use App\Models\ReceivingAccount;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Money;
use App\Support\PosTerminal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Money that leaves through the cash desk (PR-11, PG-06): cash payments of approved obligations, their voiding, and
 * refunds of unallocated customer credit. Executing is a cashier act (refunds.execute); the decision to pay was the
 * manager's approval of the obligation, and a customer refund or a void needs the manager now.
 */
final class Payouts
{
    public function __construct(private ExecuteCommand $commands, private CashRegister $cash, private Finance $finance, private ManagerApproval $approval) {}

    public function payObligation(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'refunds.execute', 'pos.obligation.paid', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->cash->active($actor, $terminal);
            $obligation = $this->finance->obligation($actor, $data, ['approved']);
            $amount = $this->finance->amount($obligation, $data);
            abort_if($amount > $this->cash->expected($session), 409, 'O pagamento excede o dinheiro esperado nesta sessão ('.Money::display($this->cash->expected($session)).').');
            $this->cash->movement($actor, $session, $command, 'expense_payment', -$amount, 'Pagamento de '.$obligation->reference().' · '.$obligation->beneficiary);
            $payment = $this->finance->apply($actor, $command, $obligation, $amount, ['method' => 'cash', 'paid_at' => LocalDate::today(), 'cash_session_id' => $session->id]);
            $session->increment('version');

            return ['type' => 'obligation', 'id' => $obligation->id, 'payment_id' => $payment->id, 'amount_cents' => $amount,
                'balance_cents' => $obligation->balance(), 'state' => $obligation->state];
        });
    }

    /** The cash comes back into the current open session; the payment stays as voided. */
    public function voidObligationPayment(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'refunds.execute', 'pos.obligation_payment.voided', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->cash->active($actor, $terminal);
            $payment = $this->finance->payment($actor, $data);
            abort_unless($payment->method === 'cash', 409, 'Este pagamento não foi em dinheiro: anula-se nas Finanças do ERP.');
            $this->approval->consume($actor, $command, 'obligation_payment_void', ['payment_id' => $payment->id, 'amount_cents' => $payment->amount_cents,
                'session_id' => $session->id], $data, 'expenses.approve');
            $this->cash->movement($actor, $session, $command, 'expense_payment_void', $payment->amount_cents, 'Anulação do pagamento #'.$payment->id.' · '.$data['reason']);
            $obligation = $this->finance->revert($actor, $command, $payment);
            $session->increment('version');

            return ['type' => 'obligation', 'id' => $obligation->id, 'payment_id' => $payment->id, 'balance_cents' => $obligation->balance()];
        });
    }

    /**
     * Return unallocated customer credit (a deposit left after an order ended). The order must not be open: while it
     * is, the deposit belongs to its deliveries. Cash leaves the session; digital is executed now with its reference.
     */
    public function refundCredit(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'refunds.execute', 'pos.customer_credit.refunded', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->cash->active($actor, $terminal);
            $receipt = CustomerReceipt::where('establishment_id', $actor->establishment_id)->with('customer')->lockForUpdate()
                ->findOrFail(is_numeric($data['receipt_id'] ?? null) ? (int) $data['receipt_id'] : 0);
            abort_if($receipt->b2b_order_id && B2bOrder::whereKey($receipt->b2b_order_id)->whereIn('state', B2bOrder::OPEN_STATES)->exists(), 409,
                'A encomenda deste sinal ainda está aberta. Cancele o remanescente antes de devolver o sinal.');
            Validator::make($data, ['method' => ['required', Rule::in(['cash', 'mpesa', 'emola', 'card'])]])->validate();
            $amount = Money::cents($data['amount'] ?? null);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Indique um valor superior a zero.']);
            }
            abort_if($amount > $receipt->available(), 409, 'A devolução excede o crédito disponível deste recebimento ('.Money::display($receipt->available()).').');
            $this->approval->consume($actor, $command, 'customer_credit_refund', ['receipt_id' => $receipt->id, 'customer' => $receipt->customer->name,
                'amount_cents' => $amount, 'available_cents' => $receipt->available(), 'method' => $data['method']], $data, 'sales.reverse.approve');
            $values = ['establishment_id' => $actor->establishment_id, 'customer_receipt_id' => $receipt->id, 'customer_id' => $receipt->customer_id,
                'cash_session_id' => $session->id, 'actor_id' => $actor->id, 'command_id' => $command, 'method' => $data['method'], 'amount_cents' => $amount, 'created_at' => now()];
            if ($data['method'] === 'cash') {
                abort_if($amount > $this->cash->expected($session), 409, 'A devolução excede o dinheiro esperado nesta sessão.');
                $this->cash->movement($actor, $session, $command, 'customer_refund', -$amount, 'Devolução de crédito a '.$receipt->customer->name.' · '.$data['reason']);
            } else {
                Validator::make($data, ['account_id' => ['required', 'integer'], 'external_reference' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._\/-]*$/D']],
                    [], ['account_id' => 'conta', 'external_reference' => 'referência'])->validate();
                $account = ReceivingAccount::where('establishment_id', $actor->establishment_id)->where('method', $data['method'])->findOrFail($data['account_id']);
                $key = Str::upper(preg_replace('/\s+/', '', trim($data['external_reference'])));
                abort_if(CustomerRefund::where('receiving_account_id', $account->id)->where('reference_key', $key)->exists(), 409, 'Esta referência já foi registada nesta conta.');
                $values += ['receiving_account_id' => $account->id, 'external_reference' => trim($data['external_reference']), 'reference_key' => $key];
            }
            $refund = CustomerRefund::create($values);
            $receipt->update(['refunded_cents' => $receipt->refunded_cents + $amount]);
            $session->increment('version');

            return ['type' => 'customer', 'id' => $receipt->customer_id, 'refund_id' => $refund->id, 'amount_cents' => $amount, 'available_cents' => $receipt->available()];
        });
    }
}
