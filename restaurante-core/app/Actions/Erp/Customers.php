<?php

namespace App\Actions\Erp;

use App\Actions\Pos\ExecuteCommand;
use App\Models\Customer;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Customer register and credit terms. Managing customers never grants credit (04-PERFIS: customers.manage). */
final class Customers
{
    public function __construct(private ExecuteCommand $commands, private Credit $credit) {}

    public function save(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'customers.manage', 'erp.customer.saved', $data, function () use ($actor, $data) {
            $customer = filled($data['id'] ?? null) ? Customer::where('establishment_id', $actor->establishment_id)->lockForUpdate()->findOrFail($data['id']) : new Customer;
            if ($customer->exists) {
                ExecuteCommand::version($customer, $data);
            }
            $data['code'] = Str::upper(trim((string) ($data['code'] ?? '')));
            $valid = Validator::make($data, [
                'code' => ['required', 'regex:/^[A-Z0-9_-]{1,40}$/', Rule::unique('customers', 'code')->where('establishment_id', $actor->establishment_id)->ignore($customer->id)],
                'kind' => ['required', Rule::in(array_keys(Customer::KINDS))],
                'name' => ['required', 'string', 'max:160'], 'contact' => ['nullable', 'string', 'max:80'],
                'tax_id' => ['nullable', 'string', 'max:40'], 'address' => ['nullable', 'string', 'max:300'], 'active' => ['sometimes', 'boolean'],
            ], [], ['code' => 'código', 'name' => 'nome', 'contact' => 'contacto', 'tax_id' => 'NUIT', 'address' => 'morada'])->validate();
            $before = $customer->exists ? $customer->only(['code', 'kind', 'name', 'contact', 'tax_id', 'address', 'active']) : null;
            $customer->fill($valid + ['active' => $customer->active ?? true]);
            $customer->establishment_id = $actor->establishment_id;
            $customer->version = $customer->exists ? $customer->version + 1 : 1;
            $customer->save();

            return ['type' => 'customer', 'id' => $customer->id, 'code' => $customer->code, 'before' => $before];
        });
    }

    /** Limit in MZN and term in days, set by the manager; removing them switches credit off for new operations. */
    public function credit(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'credit.approve', 'erp.customer.credit', $data, function () use ($actor, $data) {
            $customer = Customer::where('establishment_id', $actor->establishment_id)->lockForUpdate()->findOrFail(is_numeric($data['id'] ?? null) ? (int) $data['id'] : 0);
            ExecuteCommand::version($customer, $data);
            $before = $customer->only(['credit_limit_cents', 'credit_days', 'credit_approved_by']);
            if (empty($data['enabled'])) {
                $customer->fill(['credit_limit_cents' => null, 'credit_days' => null, 'credit_approved_by' => null, 'credit_approved_at' => null]);
            } else {
                $valid = Validator::make($data, ['credit_days' => ['required', 'integer', 'min:1', 'max:365']], [], ['credit_days' => 'prazo'])->validate();
                $limit = Money::cents($data['credit_limit'] ?? null, 'credit_limit');
                if ($limit <= 0) {
                    throw ValidationException::withMessages(['credit_limit' => 'Indique um limite superior a zero ou desative o crédito.']);
                }
                $customer->fill(['credit_limit_cents' => $limit, 'credit_days' => (int) $valid['credit_days'], 'credit_approved_by' => $actor->id, 'credit_approved_at' => now()]);
            }
            $customer->version++;
            $customer->save();

            return ['type' => 'customer', 'id' => $customer->id, 'before' => $before, 'credit_limit_cents' => $customer->credit_limit_cents,
                'credit_days' => $customer->credit_days, 'exposure_cents' => $this->credit->exposure($customer)];
        });
    }
}
