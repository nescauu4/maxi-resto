<?php

namespace App\Actions\Pos;

use App\Models\CashSession;
use App\Models\Invoice;
use App\Models\PaymentAttempt;
use App\Models\ReceivingAccount;
use App\Models\Sale;
use App\Models\User;
use App\Support\Money;
use App\Support\PosTerminal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class Payments
{
    public function __construct(private ExecuteCommand $commands, private CashRegister $cash, private Invoices $invoices) {}

    public function record(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'payments.record', 'pos.payment.recorded', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->cash->active($actor, $terminal);
            $sale = Sale::where('establishment_id', $actor->establishment_id)->findOrFail($data['sale_id'] ?? 0);
            ExecuteCommand::version($sale, $data);
            Validator::make($data, ['method' => ['required', Rule::in(['cash', 'mpesa', 'emola', 'card'])]])->validate();
            $amount = Money::cents($data['amount'] ?? null);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Indique um montante superior a zero.']);
            }
            $values = [
                'establishment_id' => $actor->establishment_id, 'sale_id' => $sale->id,
                'cash_session_id' => $session->id, 'operator_id' => $actor->id, 'method' => $data['method'],
                'amount_cents' => $amount, 'state' => 'pending', 'created_at' => now(),
            ];
            if ($data['method'] === 'cash') {
                abort_if($amount > $sale->balance(), 409, 'O montante a aplicar excede o saldo. Atualize a venda.');
                $tendered = Money::cents($data['tendered'] ?? null, 'tendered');
                if ($tendered < $amount) {
                    throw ValidationException::withMessages(['tendered' => 'O dinheiro entregue deve cobrir o valor a aplicar.']);
                }
                $values += ['tendered_cents' => $tendered, 'change_cents' => $tendered - $amount, 'verified_by' => $actor->id, 'verified_at' => now()];
                $values['state'] = 'confirmed';
                $this->cash->movement($actor, $session, $command, 'payment', $amount, 'Pagamento da venda '.$sale->id);
                $sale->paid_cents += $amount;
            } else {
                Validator::make($data, [
                    'account_id' => ['required', 'integer'], 'external_reference' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._\/-]*$/D'],
                ])->validate();
                $account = ReceivingAccount::where('establishment_id', $actor->establishment_id)->where('active', true)
                    ->where('method', $data['method'])->findOrFail($data['account_id']);
                $reference = Str::upper(preg_replace('/\s+/', '', trim($data['external_reference'])));
                abort_if(PaymentAttempt::where('receiving_account_id', $account->id)->where('reference_key', $reference)->exists(), 409, 'Esta referência já foi registada nesta conta recebedora. Consulte a tentativa existente.');
                $values += ['receiving_account_id' => $account->id, 'external_reference' => trim($data['external_reference']), 'reference_key' => $reference];
            }
            $payment = PaymentAttempt::create($values);
            $this->invoices->remember($sale, $data);
            $sale->version++;
            $sale->save();
            $session->increment('version');
            $invoice = $this->invoices->settle($actor, $terminal, $command, $sale);

            return ['type' => 'sale', 'id' => $sale->id, 'payment_id' => $payment->id, 'state' => $payment->state,
                'amount_cents' => $amount, 'change_cents' => $payment->change_cents, 'balance_cents' => $sale->balance()] + $this->issued($invoice);
        });
    }

    public function verify(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'payments.verify', 'pos.payment.verified', $data, function (int $command) use ($actor, $terminal, $data) {
            $current = $this->cash->active($actor, $terminal);
            $payment = PaymentAttempt::where('establishment_id', $actor->establishment_id)->findOrFail($data['payment_id'] ?? 0);
            abort_if($payment->method === 'cash', 409);
            if ($payment->state !== 'pending') {
                return ['type' => 'sale', 'id' => $payment->sale_id, 'payment_id' => $payment->id, 'state' => $payment->state];
            }
            Validator::make($data, [
                'verified' => ['accepted'], 'evidence' => ['required', 'string', 'min:5', 'max:300'],
            ])->validate();
            $sale = Sale::whereKey($payment->sale_id)->firstOrFail();
            // Actual externally received excess is retained as a reconciliation case, never lost.
            $state = $payment->amount_cents <= $sale->balance() ? 'confirmed' : 'divergent';
            $payment->update(['state' => $state, 'evidence' => $data['evidence'], 'verified_by' => $actor->id, 'verified_at' => now()]);
            if ($state === 'confirmed') {
                $sale->paid_cents += $payment->amount_cents;
            }
            $sale->version++;
            $sale->save();
            $origin = CashSession::findOrFail($payment->cash_session_id);
            if ($origin->state !== 'closed') {
                $origin->increment('version');
            }
            $invoice = $this->invoices->settle($actor, $terminal, $command, $sale);

            return ['type' => 'sale', 'id' => $sale->id, 'payment_id' => $payment->id, 'state' => $state,
                'origin_session_id' => $origin->id, 'verification_session_id' => $current->id,
                'after_close' => $origin->state === 'closed', 'balance_cents' => $sale->balance()] + $this->issued($invoice);
        });
    }

    /** @return array<string, int|string> */
    private function issued(?Invoice $invoice): array
    {
        return $invoice ? ['invoice_id' => $invoice->id, 'invoice' => $invoice->reference] : [];
    }
}
