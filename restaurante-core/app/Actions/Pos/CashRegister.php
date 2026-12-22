<?php

namespace App\Actions\Pos;

use App\Actions\Printing\PrintQueue;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\CashTransfer;
use App\Models\CustomerReceipt;
use App\Models\Device;
use App\Models\PaymentAttempt;
use App\Models\PaymentRefund;
use App\Models\PosOrder;
use App\Models\User;
use App\Support\Money;
use App\Support\PosTerminal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CashRegister
{
    public function __construct(private ExecuteCommand $commands, private ManagerApproval $approval, private PrintQueue $printers) {}

    public function active(User $actor, PosTerminal $terminal, bool $allowCounting = false): CashSession
    {
        $session = CashSession::where('establishment_id', $actor->establishment_id)->where('device_id', $terminal->id)
            ->where('operator_id', $actor->id)->whereIn('state', $allowCounting ? ['open', 'counting'] : ['open'])->first();
        abort_unless($session, 409, 'É necessária uma sessão de caixa aberta deste operador e terminal.');

        return $session;
    }

    public function open(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'cash.open.request', 'pos.cash.opened', $data, function (int $command) use ($actor, $terminal, $data) {
            abort_if(CashSession::where('establishment_id', $actor->establishment_id)->where('state', '<>', 'closed')
                ->where(fn ($q) => $q->where('device_id', $terminal->id)->orWhere('operator_id', $actor->id))->exists(), 409, 'O terminal ou operador já tem uma sessão ativa.');
            $cents = Money::cents($data['opening'] ?? null, 'opening');
            $this->approval->consume($actor, $command, 'open', ['device_id' => $terminal->id, 'operator_id' => $actor->id, 'opening_cents' => $cents], $data);
            $session = CashSession::create([
                'establishment_id' => $actor->establishment_id, 'device_id' => $terminal->id, 'operator_id' => $actor->id,
                'opening_cents' => $cents, 'opened_at' => now(), 'state' => 'open', 'version' => 1,
            ]);
            $this->movement($actor, $session, $command, 'opening', $cents, $data['reason']);

            return ['type' => 'cash_session', 'id' => $session->id, 'opening_cents' => $cents];
        });
    }

    public function move(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'cash.open.request', 'pos.cash.movement', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->active($actor, $terminal);
            $this->checkSession($session, $data);
            Validator::make($data, ['kind' => ['required', Rule::in(['supply', 'withdrawal'])]])->validate();
            $cents = Money::cents($data['amount'] ?? null);
            if ($cents <= 0) {
                throw ValidationException::withMessages(['amount' => 'Indique um montante superior a zero.']);
            }
            abort_if($data['kind'] === 'withdrawal' && $cents > $this->expected($session), 409, 'A sangria excede o dinheiro esperado nesta sessão.');
            $this->approval->consume($actor, $command, 'movement', ['session_id' => $session->id, 'version' => $session->version, 'kind' => $data['kind'], 'amount_cents' => $cents], $data);
            $this->movement($actor, $session, $command, $data['kind'], $data['kind'] === 'withdrawal' ? -$cents : $cents, $data['reason']);
            $session->increment('version');

            return ['type' => 'cash_session', 'id' => $session->id, 'kind' => $data['kind'], 'amount_cents' => $cents];
        });
    }

    /** First leg: the cash leaves this session towards another open register, with manager approval. */
    public function transfer(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'cash.open.request', 'pos.cash.transfer.requested', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->active($actor, $terminal);
            $this->checkSession($session, $data);
            Validator::make($data, ['target_session_id' => ['required', 'integer']])->validate();
            $target = CashSession::where('establishment_id', $actor->establishment_id)->whereKeyNot($session->id)->findOrFail($data['target_session_id']);
            abort_unless($target->state === 'open', 409, 'O caixa de destino não está aberto.');
            $cents = Money::cents($data['amount'] ?? null);
            if ($cents <= 0) {
                throw ValidationException::withMessages(['amount' => 'Indique um montante superior a zero.']);
            }
            abort_if($cents > $this->expected($session), 409, 'A transferência excede o dinheiro esperado nesta sessão.');
            $this->approval->consume($actor, $command, 'cash_transfer', ['session_id' => $session->id, 'version' => $session->version,
                'target_session_id' => $target->id, 'amount_cents' => $cents], $data);
            $transfer = CashTransfer::create(['establishment_id' => $actor->establishment_id, 'source_session_id' => $session->id,
                'target_session_id' => $target->id, 'requested_by' => $actor->id, 'request_command_id' => $command, 'amount_cents' => $cents,
                'reason' => $data['reason'], 'state' => 'pending', 'version' => 1, 'requested_at' => now()]);
            $this->movement($actor, $session, $command, 'transfer_out', -$cents, 'Transferência #'.$transfer->id.' · '.$data['reason']);
            $session->increment('version');

            return ['type' => 'cash_session', 'id' => $session->id, 'transfer_id' => $transfer->id, 'amount_cents' => $cents, 'target_session_id' => $target->id];
        });
    }

    /** Second leg, by the destination operator: accept into this session, or refuse and return the cash to the source. */
    public function resolveTransfer(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'cash.open.request', 'pos.cash.transfer.resolved', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->active($actor, $terminal);
            $valid = Validator::make($data, ['transfer_id' => ['required', 'integer'], 'decision' => ['required', Rule::in(['accept', 'reject'])],
                'note' => ['nullable', 'string', 'max:300']])->validate();
            $transfer = CashTransfer::where('establishment_id', $actor->establishment_id)->findOrFail($valid['transfer_id']);
            abort_unless($transfer->target_session_id === $session->id, 403, 'Só o caixa de destino aceita ou recusa esta transferência.');
            ExecuteCommand::version($transfer, $data);
            abort_unless($transfer->state === 'pending', 409, 'Esta transferência já foi resolvida.');
            $accept = $valid['decision'] === 'accept';
            $label = 'Transferência #'.$transfer->id;
            if ($accept) {
                $this->movement($actor, $session, $command, 'transfer_in', $transfer->amount_cents, $label.' · recebida');
                $session->increment('version');
            } else {
                $source = CashSession::findOrFail($transfer->source_session_id);
                $this->movement($actor, $source, $command, 'transfer_return', $transfer->amount_cents, $label.' · recusada e devolvida');
                $source->increment('version');
            }
            $transfer->update(['state' => $accept ? 'accepted' : 'rejected', 'resolved_by' => $actor->id, 'resolve_command_id' => $command,
                'resolved_at' => now(), 'resolution_note' => $valid['note'] ?? null, 'version' => $transfer->version + 1]);

            return ['type' => 'cash_session', 'id' => $session->id, 'transfer_id' => $transfer->id, 'state' => $transfer->state, 'amount_cents' => $transfer->amount_cents];
        });
    }

    public function count(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'cash.close.request', 'pos.cash.counting', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->active($actor, $terminal);
            $this->checkSession($session, $data);
            abort_if(CashTransfer::where('state', 'pending')->where(fn ($query) => $query->where('source_session_id', $session->id)
                ->orWhere('target_session_id', $session->id))->exists(), 409, 'Há transferências entre caixas por aceitar. Resolva-as antes de contar.');
            abort_if(PosOrder::where('cash_session_id', $session->id)->where('state', 'draft')->whereHas('lines')->exists(), 409, 'Confirme os pedidos ou remova as linhas dos rascunhos antes de iniciar a contagem.');
            $session->update(['state' => 'counting', 'version' => $session->version + 1]);
            $this->printers->openDrawer($actor, $terminal->id, $command);

            return ['type' => 'cash_session', 'id' => $session->id, 'state' => 'counting'];
        });
    }

    public function submitCount(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'cash.close.request', 'pos.cash.counted', $data, function () use ($actor, $terminal, $data) {
            $session = $this->active($actor, $terminal, true);
            $this->checkSession($session, $data);
            abort_unless($session->state === 'counting' && $session->counted_cents === null, 409, 'A contagem já foi submetida ou ainda não começou.');
            $cents = Money::cents($data['counted'] ?? null, 'counted');
            $expected = $this->expected($session);
            $session->update(['counted_cents' => $cents, 'expected_cents' => $expected, 'difference_cents' => $cents - $expected, 'version' => $session->version + 1]);

            return ['type' => 'cash_session', 'id' => $session->id, 'counted_cents' => $cents, 'expected_cents' => $expected, 'difference_cents' => $cents - $expected];
        });
    }

    public function close(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'cash.close.request', 'pos.cash.closed', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->active($actor, $terminal, true);
            $this->checkSession($session, $data);
            abort_unless($session->state === 'counting' && $session->counted_cents !== null, 409, 'Submeta primeiro a contagem.');
            $pending = PaymentAttempt::where('cash_session_id', $session->id)->unresolved()->orderBy('id')->get(['id', 'state', 'method', 'amount_cents', 'refunded_cents'])->toArray();
            $refunds = PaymentRefund::where('cash_session_id', $session->id)->where('state', 'pending')->orderBy('id')->get(['id', 'payment_id', 'amount_cents', 'method'])->toArray();
            // B2B deposits paid digitally (ERP-D) wait for confirmation like payments do.
            $deposits = CustomerReceipt::where('cash_session_id', $session->id)->where('state', 'pending')->orderBy('id')->get(['id', 'b2b_order_id', 'method', 'amount_cents'])->toArray();
            if ($pending || $refunds || $deposits) {
                Validator::make($data, ['accept_pending' => ['accepted']])->validate();
            }
            $snapshot = [
                'session_id' => $session->id, 'version' => $session->version,
                'expected_cents' => $session->expected_cents, 'counted_cents' => $session->counted_cents,
                'difference_cents' => $session->difference_cents, 'pending' => $pending, 'pending_refunds' => $refunds,
                'digital_refunded_cents' => PaymentRefund::where('verification_session_id', $session->id)->where('state', 'confirmed')->where('method', '<>', 'cash')->sum('amount_cents'),
                'digital_confirmed_cents' => PaymentAttempt::where('cash_session_id', $session->id)->where('state', 'confirmed')->where('method', '<>', 'cash')->sum('amount_cents'),
                'pending_deposits' => $deposits,
                'deposits_digital_confirmed_cents' => (int) CustomerReceipt::where('cash_session_id', $session->id)->where('state', 'confirmed')->where('method', '<>', 'cash')->sum('amount_cents'),
            ];
            $this->approval->consume($actor, $command, 'close', $snapshot, $data);
            $session->update(['state' => 'closed', 'closed_at' => now(), 'closing_snapshot' => $snapshot, 'version' => $session->version + 1]);

            return ['type' => 'cash_session', 'id' => $session->id, 'state' => 'closed', 'difference_cents' => $session->difference_cents];
        });
    }

    public function recount(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'cash.close.request', 'pos.cash.recount', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->active($actor, $terminal, true);
            $this->checkSession($session, $data);
            abort_unless($session->state === 'counting' && $session->counted_cents !== null, 409);
            $this->approval->consume($actor, $command, 'recount', ['session_id' => $session->id, 'version' => $session->version, 'previous_counted_cents' => $session->counted_cents], $data);
            $session->update(['counted_cents' => null, 'expected_cents' => null, 'difference_cents' => null, 'version' => $session->version + 1]);

            return ['type' => 'cash_session', 'id' => $session->id, 'state' => 'counting'];
        });
    }

    /** Open the drawer without moving money (give change, check notes): always with the manager's approval and a reason. */
    public function drawer(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'cash.open.request', 'pos.drawer.opened', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->active($actor, $terminal, true);
            $this->checkSession($session, $data);
            abort_unless(PrintQueue::printerFor(Device::find($terminal->id))?->printerSetting->drawer_pin, 409, 'Este caixa não tem gaveta ligada à impressora. O administrador configura-a em Impressoras.');
            $this->approval->consume($actor, $command, 'drawer', ['session_id' => $session->id, 'version' => $session->version], $data);
            $this->printers->openDrawer($actor, $terminal->id, $command);

            return ['type' => 'cash_session', 'id' => $session->id, 'drawer' => true];
        });
    }

    public function expected(CashSession $session): int
    {
        return (int) $session->movements()->sum('amount_cents');
    }

    private function checkSession(CashSession $session, array $data): void
    {
        Validator::make($data, ['session_id' => ['required', 'integer', 'min:1']])->validate();
        abort_unless($session->id === (int) $data['session_id'], 409, 'A sessão mudou. Reveja a operação.');
        ExecuteCommand::version($session, $data);
    }

    /** Every note that goes in or out passes here, so the drawer of that till opens by itself. */
    public function movement(User $actor, CashSession $session, int $command, string $kind, int $cents, string $reason): void
    {
        CashMovement::create(['establishment_id' => $actor->establishment_id, 'cash_session_id' => $session->id,
            'actor_id' => $actor->id, 'command_id' => $command, 'kind' => $kind, 'amount_cents' => $cents, 'reason' => $reason, 'created_at' => now()]);
        // A refused transfer returns to a till whose operator is not the one acting: its drawer stays closed.
        if ($kind !== 'transfer_return') {
            $this->printers->openDrawer($actor, $session->device_id, $command);
        }
    }
}
