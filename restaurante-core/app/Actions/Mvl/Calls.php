<?php

namespace App\Actions\Mvl;

use App\Actions\Pos\ExecuteCommand;
use App\Models\QrCall;
use App\Models\QrSession;
use App\Models\ServiceAccount;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

/**
 * Staff side of customer calls (MVL-C, MVL-04, TS-30): one waiter accepts a call and becomes responsible for it; the
 * others see who took it. Concluding records who and when. A bill call also tells the cash desk (MVL-A notice), and is
 * never a payment.
 */
final class Calls
{
    public function __construct(private ExecuteCommand $commands, private Customer $customer) {}

    public function accept(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'orders.create', 'mvl.call.accepted', $data, function () use ($actor, $data) {
            [$session, $call] = $this->call($actor, $data);
            if ($this->customer->ended($session)) {
                return ['type' => 'qr_call', 'id' => $call->id, 'state' => 'expired'];
            }
            abort_unless($call->state === 'open', 409, $this->taken($call));
            ExecuteCommand::version($call, $data);
            $call->update(['state' => 'accepted', 'accepted_by' => $actor->id, 'accepted_at' => now(), 'version' => $call->version + 1]);
            $bill = $call->kind === 'bill' ? $this->forwardBill($actor, $session) : null;

            return ['type' => 'qr_call', 'id' => $call->id, 'state' => 'accepted', 'kind' => $call->kind, 'bill_forwarded_to' => $bill];
        });
    }

    public function done(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'orders.create', 'mvl.call.done', $data, function () use ($actor, $data) {
            [, $call] = $this->call($actor, $data);
            abort_unless($call->state === 'accepted', 409, $call->state === 'open' ? 'Aceite a chamada antes de a concluir.' : $this->taken($call));
            ExecuteCommand::version($call, $data);
            $call->update(['state' => 'done', 'done_by' => $actor->id, 'done_at' => now(), 'version' => $call->version + 1]);

            return ['type' => 'qr_call', 'id' => $call->id, 'state' => 'done', 'kind' => $call->kind, 'accepted_by' => $call->accepted_by];
        });
    }

    /**
     * Active calls, oldest first; calls of sessions that ended meanwhile expire here and leave the list.
     *
     * @param  list<int>|null  $tables
     * @return Collection<int, QrCall>
     */
    public function active(int $establishment, ?array $tables = null): Collection
    {
        $calls = QrCall::where('establishment_id', $establishment)->whereIn('state', QrCall::ACTIVE)
            ->when($tables !== null, fn ($query) => $query->whereIn('restaurant_table_id', $tables))
            ->with(['session', 'table', 'acceptor'])->orderBy('id')->get();
        $ended = $calls->pluck('session')->unique('id')->filter(fn (QrSession $session) => $this->customer->ended($session) !== null)->pluck('id');

        return $calls->reject(fn (QrCall $call) => $ended->contains($call->qr_session_id))->values();
    }

    /**
     * The call with its session locked. The version is checked after the state, so a second waiter on an old screen
     * learns who took the call rather than only that something changed (TS-30).
     *
     * @return array{0: QrSession, 1: QrCall}
     */
    private function call(User $actor, array $data): array
    {
        Validator::make($data, ['call_id' => ['required', 'integer']])->validate();
        $call = QrCall::where('establishment_id', $actor->establishment_id)->findOrFail($data['call_id']);
        $session = QrSession::whereKey($call->qr_session_id)->lockForUpdate()->firstOrFail();
        $call = QrCall::whereKey($call->id)->lockForUpdate()->with('acceptor')->firstOrFail();

        return [$session, $call];
    }

    /** What the second waiter sees: the current state and who is responsible (TS-30). */
    private function taken(QrCall $call): string
    {
        return match ($call->state) {
            'accepted' => 'Esta chamada já foi aceite por '.$call->acceptor?->name.'.',
            'done' => 'Esta chamada já foi atendida.',
            'cancelled' => 'O cliente cancelou esta chamada.',
            default => 'Esta chamada terminou com a sessão do cliente.',
        };
    }

    /** The open table service of the session (or of its table) gets the MVL-A «conta pedida» notice, once. */
    private function forwardBill(User $actor, QrSession $session): ?int
    {
        $id = $session->service_account_id ?? Staff::openAccount($actor->establishment_id, $session->restaurant_table_id);
        $account = $id ? ServiceAccount::whereKey($id)->where('state', 'open')->with('sales')->first() : null;
        if (! $account) {
            return null;
        }
        if (! $account->billPending()) {
            $account->update(['bill_requested_at' => now(), 'bill_requested_by' => $actor->id]);
        }

        return $account->id;
    }
}
