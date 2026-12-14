<?php

namespace App\Actions\Pos;

use App\Models\CashMovement;
use App\Models\CashSession;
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
    public function __construct(private ExecuteCommand $commands, private ManagerApproval $approval) {}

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

    public function count(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'cash.close.request', 'pos.cash.counting', $data, function () use ($actor, $terminal, $data) {
            $session = $this->active($actor, $terminal);
            $this->checkSession($session, $data);
            abort_if(PosOrder::where('cash_session_id', $session->id)->where('state', 'draft')->whereHas('lines')->exists(), 409, 'Confirme os pedidos ou remova as linhas dos rascunhos antes de iniciar a contagem.');
            $session->update(['state' => 'counting', 'version' => $session->version + 1]);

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
            if ($pending || $refunds) {
                Validator::make($data, ['accept_pending' => ['accepted']])->validate();
            }
            $snapshot = [
                'session_id' => $session->id, 'version' => $session->version,
                'expected_cents' => $session->expected_cents, 'counted_cents' => $session->counted_cents,
                'difference_cents' => $session->difference_cents, 'pending' => $pending, 'pending_refunds' => $refunds,
                'digital_refunded_cents' => PaymentRefund::where('verification_session_id', $session->id)->where('state', 'confirmed')->where('method', '<>', 'cash')->sum('amount_cents'),
                'digital_confirmed_cents' => PaymentAttempt::where('cash_session_id', $session->id)->where('state', 'confirmed')->where('method', '<>', 'cash')->sum('amount_cents'),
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

    public function movement(User $actor, CashSession $session, int $command, string $kind, int $cents, string $reason): void
    {
        CashMovement::create(['establishment_id' => $actor->establishment_id, 'cash_session_id' => $session->id,
            'actor_id' => $actor->id, 'command_id' => $command, 'kind' => $kind, 'amount_cents' => $cents, 'reason' => $reason, 'created_at' => now()]);
    }
}
