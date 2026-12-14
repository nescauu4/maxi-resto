<?php

namespace App\Actions\Pos;

use App\Models\CashSession;
use App\Models\PaymentAttempt;
use App\Models\PaymentRefund;
use App\Models\Sale;
use App\Models\User;
use App\Support\Money;
use App\Support\PosTerminal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class Refunds
{
    public function __construct(private ExecuteCommand $commands, private CashRegister $cash, private ManagerApproval $approval) {}

    public function request(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'refunds.execute', 'pos.refund.requested', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->cash->active($actor, $terminal);
            $payment = PaymentAttempt::where('establishment_id', $actor->establishment_id)->findOrFail($data['payment_id'] ?? 0);
            $sale = $payment->sale;
            ExecuteCommand::version($sale, $data);
            abort_unless(in_array($payment->state, ['confirmed', 'divergent'], true), 409, 'Não há recebimento confirmado para devolver.');
            $amount = Money::cents($data['amount'] ?? null);
            $reservedPayment = (int) PaymentRefund::where('payment_id', $payment->id)->where('state', 'pending')->sum('amount_cents');
            abort_if($amount <= 0 || $amount > $payment->amount_cents - $payment->refunded_cents - $reservedPayment, 422, 'O montante excede o recebido ainda disponível para devolução.');
            $allocated = $payment->state === 'confirmed';
            $reservedSale = (int) PaymentRefund::where('sale_id', $sale->id)->where('allocated', true)->where('state', 'pending')->sum('amount_cents');
            abort_if($allocated && $amount > $sale->credit() - $reservedSale, 409, 'A venda não tem esse crédito disponível. Registe primeiro a correção comercial.');
            abort_if($payment->method === 'cash' && $amount > $this->cash->expected($session), 409, 'Dinheiro insuficiente nesta sessão. Registe um suprimento autorizado antes do reembolso.');
            $this->approval->consume($actor, $command, 'refund', ['payment_id' => $payment->id, 'sale_id' => $sale->id,
                'sale_version' => $sale->version, 'amount_cents' => $amount, 'method' => $payment->method, 'session_id' => $session->id], $data, 'sales.reverse.approve');
            $refund = PaymentRefund::create(['establishment_id' => $actor->establishment_id, 'sale_id' => $sale->id,
                'payment_id' => $payment->id, 'cash_session_id' => $session->id, 'actor_id' => $actor->id, 'command_id' => $command, 'approval_command_id' => $command,
                'receiving_account_id' => $payment->receiving_account_id, 'method' => $payment->method, 'state' => 'pending',
                'amount_cents' => $amount, 'allocated' => $allocated, 'reason' => $data['reason'], 'created_at' => now()]);
            if ($payment->method === 'cash') {
                Validator::make($data, ['cash_handed' => ['accepted']])->validate();
                $this->cash->movement($actor, $session, $command, 'refund', -$amount, 'Reembolso #'.$refund->id.': '.$data['reason']);
                $this->complete($actor, $session, $refund, $payment, $sale);
            } else {
                $sale->increment('version');
                $session->increment('version');
            }

            return ['type' => 'sale', 'id' => $sale->id, 'refund_id' => $refund->id, 'refund_state' => $refund->state,
                'amount_cents' => $amount, 'credit_cents' => $sale->credit()];
        });
    }

    public function confirm(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'refunds.execute', 'pos.refund.confirmed', $data, function () use ($actor, $terminal, $data) {
            abort_unless($actor->fresh()->hasPermission('payments.verify'), 403);
            $session = $this->cash->active($actor, $terminal);
            $refund = PaymentRefund::where('establishment_id', $actor->establishment_id)->findOrFail($data['refund_id'] ?? 0);
            abort_unless($refund->state === 'pending' && $refund->method !== 'cash', 409, 'Este reembolso já foi resolvido.');
            $approval = DB::table('pos_approvals')->where('command_id', $refund->approval_command_id)->first();
            $manager = $approval ? User::find($approval->approver_id) : null;
            abort_unless($manager && ! $manager->must_change_password && $manager->hasPermission('sales.reverse.approve', $actor->establishment_id), 403, 'A competência do aprovador foi revogada. Reautorize este reembolso antes de confirmar.');
            Validator::make($data, ['sent' => ['accepted'], 'evidence' => ['required', 'string', 'min:5', 'max:300'],
                'external_reference' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._\/-]*$/D']])->validate();
            $reference = Str::upper(preg_replace('/\s+/', '', trim($data['external_reference'])));
            abort_if(PaymentRefund::where('receiving_account_id', $refund->receiving_account_id)->where('reference_key', $reference)->exists(), 409, 'Esta referência de saída já foi usada. Consulte o reembolso existente.');
            $refund->fill(['external_reference' => trim($data['external_reference']), 'reference_key' => $reference, 'evidence' => $data['evidence']]);
            $payment = PaymentAttempt::findOrFail($refund->payment_id);
            $sale = $payment->sale;
            $this->complete($actor, $session, $refund, $payment, $sale);

            return ['type' => 'sale', 'id' => $sale->id, 'refund_id' => $refund->id, 'refund_state' => 'confirmed',
                'amount_cents' => $refund->amount_cents, 'credit_cents' => $sale->credit(), 'origin_session_id' => $refund->cash_session_id,
                'verification_session_id' => $session->id];
        });
    }

    public function reauthorize(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'refunds.execute', 'pos.refund.reauthorized', $data, function (int $command) use ($actor, $terminal, $data) {
            $this->cash->active($actor, $terminal);
            $refund = PaymentRefund::where('establishment_id', $actor->establishment_id)->findOrFail($data['refund_id'] ?? 0);
            abort_unless($refund->state === 'pending', 409);
            $this->approval->consume($actor, $command, 'refund', ['refund_id' => $refund->id, 'amount_cents' => $refund->amount_cents,
                'payment_id' => $refund->payment_id, 'method' => $refund->method], $data, 'sales.reverse.approve');
            $before = $refund->approval_command_id;
            $refund->update(['approval_command_id' => $command]);
            $refund->sale->increment('version');

            return ['type' => 'sale', 'id' => $refund->sale_id, 'refund_id' => $refund->id, 'before' => ['approval_command_id' => $before]];
        });
    }

    public function void(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'refunds.execute', 'pos.refund.voided', $data, function (int $command) use ($actor, $terminal, $data) {
            $this->cash->active($actor, $terminal);
            $refund = PaymentRefund::where('establishment_id', $actor->establishment_id)->findOrFail($data['refund_id'] ?? 0);
            abort_unless($refund->state === 'pending', 409, 'Uma saída confirmada não pode ser anulada.');
            Validator::make($data, ['not_sent' => ['accepted']])->validate();
            $this->approval->consume($actor, $command, 'refund_void', ['refund_id' => $refund->id, 'amount_cents' => $refund->amount_cents], $data, 'sales.reverse.approve');
            $refund->update(['state' => 'voided']);
            $refund->sale->increment('version');
            CashSession::whereKey($refund->cash_session_id)->where('state', '<>', 'closed')->increment('version');

            return ['type' => 'sale', 'id' => $refund->sale_id, 'refund_id' => $refund->id, 'refund_state' => 'voided', 'reason' => $data['reason']];
        });
    }

    private function complete(User $actor, CashSession $session, PaymentRefund $refund, PaymentAttempt $payment, Sale $sale): void
    {
        abort_if($refund->amount_cents > $payment->amount_cents - $payment->refunded_cents, 409, 'O montante já foi devolvido.');
        abort_if($refund->allocated && $refund->amount_cents > $sale->credit(), 409, 'O crédito disponível mudou. Reveja o reembolso.');
        $payment->refunded_cents += $refund->amount_cents;
        $payment->save();
        if ($refund->allocated) {
            $sale->refunded_cents += $refund->amount_cents;
        }
        $sale->version++;
        $sale->save();
        $refund->fill(['state' => 'confirmed', 'confirmed_at' => now(), 'confirmed_by' => $actor->id, 'verification_session_id' => $session->id])->save();
        CashSession::whereIn('id', array_unique([$session->id, $refund->cash_session_id, $payment->cash_session_id]))
            ->where('state', '<>', 'closed')->increment('version');
    }
}
