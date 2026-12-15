<?php

namespace App\Actions\Erp;

use App\Actions\Pos\ExecuteCommand;
use App\Actions\Pos\ManagerApproval;
use App\Models\FinanceObligation;
use App\Models\ObligationPayment;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Operational finance (PR-11, ERP-09): expenses requested by finance and approved by the manager, supplier invoices of
 * received purchases, and payments that reduce the balance. Approving never pays; a payment never creates another
 * expense (RN-18). Cash leaves only through an open cash session (see Pos\Payouts); here only non-cash methods.
 */
final class Finance
{
    public const NON_CASH = ['transfer', 'mpesa', 'emola', 'card', 'cheque'];

    public function __construct(private ExecuteCommand $commands, private ManagerApproval $approval) {}

    /** Create or edit an expense while it waits for approval. */
    public function saveExpense(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'expenses.manage', 'erp.expense.saved', $data, function () use ($actor, $data) {
            $expense = filled($data['id'] ?? null) ? $this->obligation($actor, $data, ['requested']) : new FinanceObligation;
            abort_if($expense->exists && $expense->kind !== 'expense', 409, 'Só despesas se editam aqui.');
            $valid = Validator::make($data, [
                'category' => ['required', Rule::in(array_diff(array_keys(FinanceObligation::CATEGORIES), ['purchases']))],
                'description' => ['required', 'string', 'max:300'], 'beneficiary' => ['required', 'string', 'max:160'],
                'due_at' => ['nullable', 'date_format:Y-m-d'], 'evidence' => ['nullable', 'string', 'max:300'],
                'document_reference' => ['nullable', 'string', 'max:80'], 'supplier_id' => ['nullable', 'integer'],
            ], [], ['category' => 'categoria', 'description' => 'descrição', 'beneficiary' => 'beneficiário', 'due_at' => 'vencimento',
                'evidence' => 'comprovativo', 'document_reference' => 'documento'])->validate();
            $amount = Money::cents($data['amount'] ?? null);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Indique um valor superior a zero.']);
            }
            $supplier = filled($valid['supplier_id'] ?? null) ? Supplier::where('establishment_id', $actor->establishment_id)->findOrFail($valid['supplier_id']) : null;
            $before = $expense->exists ? $expense->only(['category', 'beneficiary', 'amount_cents', 'due_at']) : null;
            $expense->fill(['kind' => 'expense', 'category' => $valid['category'], 'description' => $valid['description'], 'beneficiary' => $valid['beneficiary'],
                'supplier_id' => $supplier?->id, 'amount_cents' => $amount, 'due_at' => $valid['due_at'] ?? null, 'evidence' => $valid['evidence'] ?? null]
                + $this->document($actor, $supplier?->id, $valid['document_reference'] ?? null, $expense->id));
            if (! $expense->exists) {
                $expense->fill(['establishment_id' => $actor->establishment_id, 'state' => 'requested', 'paid_cents' => 0, 'created_by' => $actor->id, 'version' => 1]);
            } else {
                $expense->version++;
            }
            $expense->save();

            return ['type' => 'obligation', 'id' => $expense->id, 'amount_cents' => $expense->amount_cents, 'state' => $expense->state, 'before' => $before];
        });
    }

    /** The manager approves the amount, beneficiary and reason; approval does not pay (ERP-09). */
    public function approve(User $actor, array $data): array
    {
        return $this->decide($actor, $data, 'approved', 'erp.expense.approved');
    }

    public function reject(User $actor, array $data): array
    {
        return $this->decide($actor, $data, 'rejected', 'erp.expense.rejected');
    }

    /** Cancel an approved obligation that has nothing paid (e.g. a duplicated invoice). Payments must be voided first. */
    public function cancel(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'expenses.approve', 'erp.obligation.cancelled', $data, function () use ($actor, $data) {
            $obligation = $this->obligation($actor, $data, ['requested', 'approved']);
            abort_if($obligation->paid_cents > 0, 409, 'Esta obrigação tem pagamentos. Anule-os primeiro; o histórico fica.');
            $note = $this->note($data, true);
            $obligation->update(['state' => 'cancelled', 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => $note, 'version' => $obligation->version + 1]);

            return ['type' => 'obligation', 'id' => $obligation->id, 'state' => 'cancelled'];
        });
    }

    /**
     * Supplier invoice of a received purchase: the amount is the received value of the approved purchase (receipts are
     * integral, PR-09), so the obligation is already approved. One obligation per purchase and per supplier document.
     */
    public function registerInvoice(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'expenses.manage', 'erp.supplier_invoice.registered', $data, function () use ($actor, $data) {
            $purchase = PurchaseOrder::where('establishment_id', $actor->establishment_id)->with('supplier')->lockForUpdate()
                ->findOrFail(is_numeric($data['purchase_id'] ?? null) ? (int) $data['purchase_id'] : 0);
            abort_unless($purchase->state === 'received', 409, 'Só compras recebidas geram conta a pagar.');
            abort_if(FinanceObligation::where('purchase_order_id', $purchase->id)->exists(), 409, 'A compra '.$purchase->reference().' já tem conta a pagar.');
            $valid = Validator::make($data, ['document_reference' => ['required', 'string', 'max:80'], 'due_at' => ['nullable', 'date_format:Y-m-d'],
                'evidence' => ['nullable', 'string', 'max:300']], [], ['document_reference' => 'documento do fornecedor', 'due_at' => 'vencimento'])->validate();
            $obligation = FinanceObligation::create(['establishment_id' => $actor->establishment_id, 'kind' => 'supplier', 'category' => 'purchases',
                'description' => 'Compra '.$purchase->reference(), 'beneficiary' => $purchase->supplier->name, 'supplier_id' => $purchase->supplier_id,
                'purchase_order_id' => $purchase->id, 'amount_cents' => $purchase->total_cents, 'paid_cents' => 0, 'due_at' => $valid['due_at'] ?? null,
                'evidence' => $valid['evidence'] ?? null, 'state' => 'approved', 'created_by' => $actor->id, 'decided_by' => $purchase->approved_by,
                'decided_at' => $purchase->approved_at, 'decision_note' => 'Compra aprovada e recebida', 'version' => 1]
                + $this->document($actor, $purchase->supplier_id, $valid['document_reference'], null));

            return ['type' => 'obligation', 'id' => $obligation->id, 'amount_cents' => $obligation->amount_cents, 'purchase_id' => $purchase->id];
        });
    }

    /** Non-cash payment executed outside the cash desk (bank transfer, wallet, card, cheque), with its reference. */
    public function pay(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'expenses.manage', 'erp.obligation.paid', $data, function (int $command) use ($actor, $data) {
            $obligation = $this->obligation($actor, $data, ['approved']);
            $valid = Validator::make($data, ['method' => ['required', Rule::in(self::NON_CASH)], 'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.LocalDate::today()],
                'paid_from' => ['required', 'string', 'max:80'], 'external_reference' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._\/-]*$/D']],
                [], ['method' => 'meio', 'paid_at' => 'data do pagamento', 'paid_from' => 'conta de saída', 'external_reference' => 'referência'])->validate();
            $amount = $this->amount($obligation, $data);
            $key = Str::upper(preg_replace('/\s+/', '', trim($valid['external_reference'])));
            abort_if(ObligationPayment::where('establishment_id', $actor->establishment_id)->where('method', $valid['method'])->where('state', 'confirmed')->where('reference_key', $key)->exists(),
                409, 'Esta referência de pagamento já foi registada.');
            $payment = $this->apply($actor, $command, $obligation, $amount, ['method' => $valid['method'], 'paid_at' => $valid['paid_at'],
                'paid_from' => $valid['paid_from'], 'external_reference' => trim($valid['external_reference']), 'reference_key' => $key]);

            return ['type' => 'obligation', 'id' => $obligation->id, 'payment_id' => $payment->id, 'amount_cents' => $amount,
                'balance_cents' => $obligation->balance(), 'state' => $obligation->state];
        });
    }

    /** Void a mistaken non-cash payment with the manager's approval; the obligation balance comes back, history stays. */
    public function voidPayment(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'expenses.manage', 'erp.obligation_payment.voided', $data, function (int $command) use ($actor, $data) {
            $payment = $this->payment($actor, $data);
            abort_if($payment->method === 'cash', 409, 'Pagamentos em dinheiro anulam-se no caixa, para o dinheiro voltar a uma sessão aberta.');
            $this->approval->consume($actor, $command, 'obligation_payment_void', ['payment_id' => $payment->id, 'amount_cents' => $payment->amount_cents,
                'method' => $payment->method, 'reference' => $payment->external_reference], $data, 'expenses.approve');
            $obligation = $this->revert($actor, $command, $payment);

            return ['type' => 'obligation', 'id' => $obligation->id, 'payment_id' => $payment->id, 'balance_cents' => $obligation->balance()];
        });
    }

    /**
     * Record a payment and reduce the balance. Shared with the cash desk.
     *
     * @param  array<string, mixed>  $values
     */
    public function apply(User $actor, int $command, FinanceObligation $obligation, int $amount, array $values): ObligationPayment
    {
        $payment = ObligationPayment::create($values + ['establishment_id' => $actor->establishment_id, 'obligation_id' => $obligation->id, 'state' => 'confirmed',
            'amount_cents' => $amount, 'actor_id' => $actor->id, 'command_id' => $command, 'created_at' => now()]);
        $paid = $obligation->paid_cents + $amount;
        $obligation->update(['paid_cents' => $paid, 'state' => $paid === $obligation->amount_cents ? 'paid' : 'approved', 'version' => $obligation->version + 1]);

        return $payment;
    }

    public function revert(User $actor, int $command, ObligationPayment $payment): FinanceObligation
    {
        $obligation = FinanceObligation::whereKey($payment->obligation_id)->lockForUpdate()->firstOrFail();
        abort_if($obligation->state === 'cancelled', 409);
        $payment->update(['state' => 'voided', 'voided_by' => $actor->id, 'voided_at' => now(), 'void_command_id' => $command]);
        $obligation->update(['paid_cents' => $obligation->paid_cents - $payment->amount_cents, 'state' => 'approved', 'version' => $obligation->version + 1]);

        return $obligation;
    }

    /** @param  list<string>  $states */
    public function obligation(User $actor, array $data, array $states): FinanceObligation
    {
        $obligation = FinanceObligation::where('establishment_id', $actor->establishment_id)->lockForUpdate()
            ->findOrFail(is_numeric($data['id'] ?? null) ? (int) $data['id'] : 0);
        ExecuteCommand::version($obligation, $data);
        abort_unless(in_array($obligation->state, $states, true), 409, $obligation->reference().' está «'.FinanceObligation::STATES[$obligation->state].'».');

        return $obligation;
    }

    public function payment(User $actor, array $data): ObligationPayment
    {
        $payment = ObligationPayment::where('establishment_id', $actor->establishment_id)->lockForUpdate()
            ->findOrFail(is_numeric($data['payment_id'] ?? null) ? (int) $data['payment_id'] : 0);
        abort_unless($payment->state === 'confirmed', 409, 'Este pagamento já foi anulado.');

        return $payment;
    }

    /** Amount of a payment: positive, at most the balance (partial payments allowed, TS-48). */
    public function amount(FinanceObligation $obligation, array $data): int
    {
        $amount = Money::cents($data['amount'] ?? null);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Indique um valor superior a zero.']);
        }
        abort_if($amount > $obligation->balance(), 409, 'O pagamento excede o saldo de '.$obligation->reference().' ('.Money::display($obligation->balance()).').');

        return $amount;
    }

    private function decide(User $actor, array $data, string $state, string $audit): array
    {
        return $this->commands->run($actor, null, 'expenses.approve', $audit, $data, function () use ($actor, $data, $state) {
            $expense = $this->obligation($actor, $data, ['requested']);
            $note = $this->note($data, $state === 'rejected');
            $expense->update(['state' => $state, 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => $note, 'version' => $expense->version + 1]);

            // Profiles accumulate (04-PERFIS): whoever registered the expense may also approve it, and that is recorded.
            return ['type' => 'obligation', 'id' => $expense->id, 'state' => $state, 'amount_cents' => $expense->amount_cents, 'beneficiary' => $expense->beneficiary,
                'self_approved' => $expense->created_by === $actor->id];
        });
    }

    private function note(array $data, bool $required): ?string
    {
        return Validator::make($data, ['note' => [$required ? 'required' : 'nullable', 'string', 'min:5', 'max:500']], [], ['note' => 'motivo'])->validate()['note'] ?? null;
    }

    /** @return array{document_reference: ?string, document_key: ?string} */
    private function document(User $actor, ?int $supplier, ?string $reference, ?int $ignore): array
    {
        $reference = filled($reference) ? trim($reference) : null;
        $key = $reference ? Str::upper(preg_replace('/\s+/', '', $reference)) : null;
        if ($key && $supplier && FinanceObligation::where('establishment_id', $actor->establishment_id)->where('supplier_id', $supplier)->where('document_key', $key)
            ->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists()) {
            throw ValidationException::withMessages(['document_reference' => 'Este documento do fornecedor já está registado.']);
        }

        return ['document_reference' => $reference, 'document_key' => $key];
    }
}
