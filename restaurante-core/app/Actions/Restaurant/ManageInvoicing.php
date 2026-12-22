<?php

namespace App\Actions\Restaurant;

use App\Models\Establishment;
use App\Models\InvoiceSetting;
use App\Models\TaxRate;
use App\Models\User;
use App\Support\Audit;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Fiscal data and IVA rates (DEC-026, PR-16). Every legal value is typed by the administrator, who confirms it with the
 * accountant; issued documents keep their own copy, so a change here only affects the next ones.
 */
final class ManageInvoicing
{
    public function save(User $actor, array $data): InvoiceSetting
    {
        return $this->locked($actor, function (Establishment $establishment) use ($actor, $data) {
            $settings = InvoiceSetting::where('establishment_id', $establishment->id)->first() ?? new InvoiceSetting(['version' => 0]);
            $data['nuit'] = is_string($data['nuit'] ?? null) ? preg_replace('/\s+/', '', $data['nuit']) : null;
            $valid = Validator::make($data, [
                'version' => ['required', 'integer', 'min:0'],
                'legal_name' => ['required', 'string', 'max:160'], 'nuit' => ['required', 'regex:/^[0-9]{9}$/D'], 'address' => ['required', 'string', 'max:255'],
                'charges_vat' => ['required', 'boolean'],
                'vat_note' => ['nullable', 'required_if_declined:charges_vat', 'string', 'max:200'],
                'default_tax_rate_id' => ['nullable', 'integer', Rule::exists('tax_rates', 'id')->where('establishment_id', $establishment->id)->where('active', true)],
                'authorization' => ['nullable', 'string', 'max:160'], 'enabled' => ['required', 'boolean'],
                'reason' => ['required', 'string', 'min:5', 'max:500'],
            ], ['nuit.regex' => 'O NUIT tem 9 algarismos.', 'vat_note.required_if_declined' => 'Escreva a menção que deve sair na fatura (confirme-a com o contabilista).'],
                ['legal_name' => 'nome legal', 'address' => 'morada', 'authorization' => 'autorização', 'vat_note' => 'menção'])->validate();
            abort_if((int) $valid['version'] !== (int) $settings->version, 409, 'Estes dados foram alterados por outra pessoa. Recarregue a página.');
            $rate = $valid['charges_vat'] ? ($valid['default_tax_rate_id'] ?? null) : $settings->default_tax_rate_id;
            if ($valid['charges_vat'] && ! $rate) {
                $percent = $this->basisPoints($data['standard_rate'] ?? null, 'standard_rate');
                $rate = $this->createRate($establishment, 'IVA '.TaxRate::percent($percent), $percent, null)->id;
            }
            if ($valid['enabled'] && $establishment->live_at !== null && ! ($valid['authorization'] ?? null)) {
                throw ValidationException::withMessages(['authorization' => 'Para emitir faturas reais, escreva a referência da autorização da Autoridade Tributária.']);
            }
            $before = $this->snapshot($establishment, $settings);
            $establishment->fill(collect($valid)->only(['legal_name', 'address'])->all());
            if ($establishment->isDirty()) {
                $establishment->version++;
                $establishment->save();
            }
            $settings->fill(collect($valid)->only(['nuit', 'charges_vat', 'enabled'])->all() + [
                'establishment_id' => $establishment->id, 'vat_note' => $valid['charges_vat'] ? null : $valid['vat_note'],
                'default_tax_rate_id' => $rate, 'authorization' => $valid['authorization'] ?? null, 'updated_by' => $actor->id,
                'enabled_at' => $valid['enabled'] ? ($settings->enabled_at ?? now()) : null,
            ]);
            $settings->version = $settings->version + 1;
            $settings->save();
            Audit::entity($actor, 'invoicing.updated', 'establishment', $establishment->id, $before, $this->snapshot($establishment, $settings->refresh()), $valid['reason']);

            return $settings;
        });
    }

    public function addRate(User $actor, array $data): TaxRate
    {
        return $this->locked($actor, function (Establishment $establishment) use ($actor, $data) {
            $percent = $this->basisPoints($data['rate'] ?? null, 'rate');
            $valid = Validator::make($data, [
                'name' => ['required', 'string', 'max:60', Rule::unique('tax_rates', 'name')->where('establishment_id', $establishment->id)],
                'note' => ['nullable', Rule::requiredIf($percent === 0), 'string', 'max:200'],
                'reason' => ['required', 'string', 'min:5', 'max:500'],
            ], ['note.required' => 'Uma taxa de 0% precisa do motivo que sai na fatura.'], ['name' => 'nome da taxa', 'note' => 'motivo da isenção'])->validate();
            $rate = $this->createRate($establishment, $valid['name'], $percent, $valid['note'] ?? null);
            Audit::entity($actor, 'invoicing.rate_created', 'tax_rates', $rate->id, [], ['name' => $rate->name, 'rate' => TaxRate::percent($percent), 'active' => true], $valid['reason']);

            return $rate;
        });
    }

    /** Rates are never edited or deleted, only switched off for new choices. */
    public function toggleRate(User $actor, int $id, array $data): TaxRate
    {
        return $this->locked($actor, function (Establishment $establishment) use ($actor, $id, $data) {
            $rate = TaxRate::where('establishment_id', $establishment->id)->findOrFail($id);
            $valid = Validator::make($data, ['active' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:5', 'max:500']])->validate();
            $inUse = InvoiceSetting::where('default_tax_rate_id', $rate->id)->exists() || DB::table('products')->where('tax_rate_id', $rate->id)->exists();
            abort_if(! $valid['active'] && $inUse, 409, 'Esta taxa é a normal ou está escolhida em produtos. Mude-os primeiro.');
            $before = ['active' => $rate->active];
            $rate->update(['active' => $valid['active']]);
            Audit::entity($actor, 'invoicing.rate_changed', 'tax_rates', $rate->id, $before, ['name' => $rate->name, 'active' => $rate->active], $valid['reason']);

            return $rate;
        });
    }

    private function createRate(Establishment $establishment, string $name, int $basisPoints, ?string $note): TaxRate
    {
        return TaxRate::create(['establishment_id' => $establishment->id, 'name' => $name, 'rate_bp' => $basisPoints, 'note' => $note, 'active' => true]);
    }

    private function basisPoints(mixed $value, string $field): int
    {
        $percent = BigDecimal::of(Money::decimal(is_string($value) ? str_replace(',', '.', trim($value)) : $value, $field, 2, 3));
        if ($percent->isGreaterThan(100)) {
            throw ValidationException::withMessages([$field => 'A taxa não pode passar de 100%.']);
        }

        return $percent->multipliedBy(100)->toInt();
    }

    private function snapshot(Establishment $establishment, InvoiceSetting $settings): array
    {
        return $establishment->only(['legal_name', 'address']) + ($settings->exists
            ? $settings->only(['nuit', 'charges_vat', 'vat_note', 'authorization', 'enabled', 'version']) + ['default_rate' => $settings->defaultRate?->name] : []);
    }

    /**
     * @template T
     *
     * @param  callable(Establishment): T  $work
     * @return T
     */
    private function locked(User $actor, callable $work): mixed
    {
        return DB::transaction(function () use ($actor, $work) {
            $establishment = Establishment::whereKey($actor->establishment_id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->fresh()->hasPermission('settings.manage'), 403);

            return $work($establishment);
        });
    }
}
