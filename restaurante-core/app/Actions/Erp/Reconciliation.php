<?php

namespace App\Actions\Erp;

use App\Actions\Pos\ExecuteCommand;
use App\Actions\Pos\ManagerApproval;
use App\Models\CustomerReceipt;
use App\Models\PaymentAttempt;
use App\Models\ReceivingAccount;
use App\Models\ReconciliationLine;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Digital reconciliation (ERP-09, PR-03). Finance enters each line of the account statement; it is linked by account
 * and reference to the payment or deposit already registered at the cash desk, never by amount alone, and never creates
 * a receipt. Cases: exact match, different amount, received without any record, and duplicate reference (refused).
 * The manager resolves the open cases; effects on payments stay with the cash desk.
 */
final class Reconciliation
{
    public function __construct(private ExecuteCommand $commands, private ManagerApproval $approval) {}

    public function record(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'payments.reconcile', 'erp.reconciliation.recorded', $data, function (int $command) use ($actor, $data) {
            $valid = Validator::make($data, ['account_id' => ['required', 'integer'], 'observed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.LocalDate::today()],
                'external_reference' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._\/-]*$/D']],
                [], ['account_id' => 'conta', 'observed_on' => 'data do extrato', 'external_reference' => 'referência'])->validate();
            $account = ReceivingAccount::where('establishment_id', $actor->establishment_id)->findOrFail($valid['account_id']);
            $amount = Money::cents($data['amount'] ?? null);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Indique um valor superior a zero.']);
            }
            $key = Str::upper(preg_replace('/\s+/', '', trim($valid['external_reference'])));
            $previous = ReconciliationLine::where('receiving_account_id', $account->id)->where('reference_key', $key)->first();
            abort_if($previous, 409, 'Referência duplicada: já foi reconciliada em '.$previous?->observed_on->format('d/m/Y').'. Não se cria outro recebimento.');
            [$type, $match] = $this->find($account, $key);
            $expected = $match?->amount_cents;
            $status = $match === null ? 'unmatched' : ($expected === $amount ? 'matched' : 'divergent');
            $line = ReconciliationLine::create(['establishment_id' => $actor->establishment_id, 'receiving_account_id' => $account->id,
                'external_reference' => trim($valid['external_reference']), 'reference_key' => $key, 'observed_on' => $valid['observed_on'], 'amount_cents' => $amount,
                'match_type' => $type, 'match_id' => $match?->id, 'expected_cents' => $expected, 'status' => $status, 'created_by' => $actor->id,
                'command_id' => $command, 'created_at' => now()]);

            return ['type' => 'reconciliation', 'id' => $line->id, 'status' => $status, 'match_type' => $type, 'match_id' => $match?->id,
                'match_state' => $match?->state, 'expected_cents' => $expected, 'amount_cents' => $amount];
        });
    }

    /** The manager records how a case was settled (e.g. refund done, payment registered late, bank error). */
    public function resolve(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'payments.reconcile', 'erp.reconciliation.resolved', $data, function (int $command) use ($actor, $data) {
            $line = ReconciliationLine::where('establishment_id', $actor->establishment_id)->lockForUpdate()
                ->findOrFail(is_numeric($data['line_id'] ?? null) ? (int) $data['line_id'] : 0);
            abort_unless(in_array($line->status, ['divergent', 'unmatched'], true), 409, 'Este caso não está em aberto.');
            $this->approval->consume($actor, $command, 'reconciliation_resolve', ['line_id' => $line->id, 'status' => $line->status,
                'amount_cents' => $line->amount_cents, 'expected_cents' => $line->expected_cents], $data, 'expenses.approve');
            $before = $line->status;
            $line->update(['status' => 'resolved', 'resolution_note' => $data['reason'], 'resolved_by' => $actor->id, 'resolved_at' => now()]);

            return ['type' => 'reconciliation', 'id' => $line->id, 'status' => 'resolved', 'before' => ['status' => $before]];
        });
    }

    /** @return array{0: ?string, 1: PaymentAttempt|CustomerReceipt|null} */
    private function find(ReceivingAccount $account, string $key): array
    {
        $payment = PaymentAttempt::where('receiving_account_id', $account->id)->where('reference_key', $key)->first();
        if ($payment) {
            return ['payment', $payment];
        }
        $receipt = CustomerReceipt::where('receiving_account_id', $account->id)->where('reference_key', $key)->first();

        return $receipt ? ['customer_receipt', $receipt] : [null, null];
    }
}
