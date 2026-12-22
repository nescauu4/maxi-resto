<?php

namespace App\Actions\Pos;

use App\Models\CashSession;
use App\Models\PaymentAttempt;
use App\Models\Sale;
use App\Models\User;
use App\Support\Money;
use App\Support\PosTerminal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class Corrections
{
    public function __construct(private ExecuteCommand $commands, private CashRegister $cash, private ManagerApproval $approval, private Invoices $invoices) {}

    public function adjust(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'sales.confirm', 'pos.sale.adjusted', $data, function (int $command) use ($actor, $terminal, $data) {
            $this->cash->active($actor, $terminal);
            $sale = Sale::where('establishment_id', $actor->establishment_id)->findOrFail($data['sale_id'] ?? 0);
            abort_if($sale->b2b_order_id !== null, 409, 'Correções de vendas de encomendas B2B ainda não estão disponíveis: o sinal alocado não tem reembolso automático.');
            ExecuteCommand::version($sale, $data);
            Validator::make($data, ['kind' => ['required', Rule::in(['return', 'cancel'])],
                'physical_state' => ['required', Rule::in(['not_used', 'used'])],
                'destination' => ['required_if:physical_state,used', 'nullable', 'string', 'max:300'],
            ])->validate();
            $lines = $data['kind'] === 'cancel' ? $sale->lines()->orderBy('id')->get() : collect([$sale->lines()->findOrFail($data['line_id'] ?? 0)]);
            $effects = [];
            $amount = 0;
            foreach ($lines as $line) {
                $prior = DB::table('sale_adjustment_lines')->where('sale_line_id', $line->id);
                $returned = BigDecimal::of((string) (clone $prior)->sum('quantity'));
                $remaining = BigDecimal::of($line->quantity)->minus($returned);
                if ($data['kind'] === 'cancel' && $remaining->isZero()) {
                    continue;
                }
                $quantity = $data['kind'] === 'cancel' ? (string) $remaining : Money::decimal($data['quantity'] ?? null, 'quantity', 6, 6);
                $decimal = BigDecimal::of($quantity);
                abort_if($decimal->isZero() || $decimal->isGreaterThan($remaining), 422, 'A quantidade excede o que ainda pode ser devolvido.');
                abort_if($line->unit === 'un' && $decimal->strippedOfTrailingZeros()->getScale() > 0, 422, 'Devolva uma quantidade inteira para produtos por unidade.');
                // Cumulative rounding conserves the exact original net amount on the final return.
                $cumulative = BigDecimal::of($line->total_cents)->multipliedBy($returned->plus($decimal))
                    ->dividedBy($line->quantity, 0, RoundingMode::HalfUp)->toInt();
                $cents = $cumulative - (int) (clone $prior)->sum('amount_cents');
                $amount += $cents;
                $effects[] = ['establishment_id' => $actor->establishment_id, 'sale_line_id' => $line->id,
                    'quantity' => $quantity, 'amount_cents' => $cents, 'physical_state' => $data['physical_state'], 'destination' => $data['destination'] ?? null];
            }
            abort_if(! $effects || $amount + $sale->adjusted_cents > $sale->total_cents, 409, 'Não existem quantidades por corrigir nesta seleção.');
            $this->approval->consume($actor, $command, 'sale_adjustment', ['sale_id' => $sale->id, 'version' => $sale->version,
                'kind' => $data['kind'], 'amount_cents' => $amount, 'lines' => $effects], $data, 'sales.reverse.approve');
            $adjustment = DB::table('sale_adjustments')->insertGetId([
                'establishment_id' => $actor->establishment_id, 'sale_id' => $sale->id, 'actor_id' => $actor->id,
                'command_id' => $command, 'kind' => $data['kind'], 'amount_cents' => $amount, 'reason' => $data['reason'], 'created_at' => now(),
            ]);
            foreach ($effects as $effect) {
                DB::table('sale_adjustment_lines')->insert($effect + ['adjustment_id' => $adjustment]);
            }
            $sale->adjusted_cents += $amount;
            $sale->version++;
            $sale->save();
            // An invoiced sale gets its credit note; one that the correction leaves settled gets its invoice.
            $document = $this->invoices->creditAdjustment($actor, $terminal, $command, $sale, $adjustment, $data['reason'])
                ?? $this->invoices->settle($actor, $terminal, $command, $sale);

            return ['type' => 'sale', 'id' => $sale->id, 'adjustment_id' => $adjustment, 'amount_cents' => $amount,
                'balance_cents' => $sale->balance(), 'credit_cents' => $sale->credit()] + ($document ? [$document->kind => $document->reference] : []);
        });
    }

    public function rejectPayment(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'payments.record', 'pos.payment.rejected', $data, function (int $command) use ($actor, $terminal, $data) {
            $this->cash->active($actor, $terminal);
            $payment = PaymentAttempt::where('establishment_id', $actor->establishment_id)->findOrFail($data['payment_id'] ?? 0);
            $sale = $payment->sale;
            ExecuteCommand::version($sale, $data);
            abort_unless($payment->state === 'pending' && $payment->method !== 'cash', 409, 'Só uma tentativa pendente pode ser rejeitada sem reembolso.');
            Validator::make($data, ['not_received' => ['accepted']])->validate();
            $this->approval->consume($actor, $command, 'payment_rejection', ['payment_id' => $payment->id, 'sale_id' => $sale->id,
                'version' => $sale->version, 'amount_cents' => $payment->amount_cents], $data, 'sales.reverse.approve');
            $payment->update(['state' => 'rejected']);
            $sale->increment('version');
            CashSession::whereKey($payment->cash_session_id)->where('state', '<>', 'closed')->increment('version');

            return ['type' => 'sale', 'id' => $sale->id, 'payment_id' => $payment->id, 'state' => 'rejected', 'reason' => $data['reason']];
        });
    }
}
