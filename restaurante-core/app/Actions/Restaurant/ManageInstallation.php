<?php

namespace App\Actions\Restaurant;

use App\Models\DeliveryZone;
use App\Models\Device;
use App\Models\Establishment;
use App\Models\Hall;
use App\Models\PurchaseOrder;
use App\Models\RestaurantTable;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\User;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ManageInstallation
{
    public const TYPES = ['halls' => Hall::class, 'tables' => RestaurantTable::class, 'devices' => Device::class, 'zones' => DeliveryZone::class, 'locations' => StockLocation::class];

    public function permission(string $kind): string
    {
        return $kind === 'devices' ? 'devices.manage' : 'settings.manage';
    }

    public function find(User $actor, string $kind, int $id): Model
    {
        abort_unless(isset(self::TYPES[$kind]), 404);

        return self::TYPES[$kind]::where('establishment_id', $actor->establishment_id)->findOrFail($id);
    }

    public function save(User $actor, string $kind, ?int $id, array $data): Model
    {
        abort_unless(isset(self::TYPES[$kind]), 404);
        abort_unless($actor->fresh()->hasPermission($this->permission($kind)), 403);

        return DB::transaction(function () use ($actor, $kind, $id, $data) {
            Establishment::whereKey($actor->establishment_id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->fresh()->hasPermission($this->permission($kind)), 403);
            $class = self::TYPES[$kind];
            $model = $id ? $this->find($actor, $kind, $id) : new $class;
            if ($id) {
                $this->version($model, $data);
            }
            if (isset($data['code']) && is_string($data['code'])) {
                $data['code'] = Str::upper(trim($data['code']));
            }
            $rules = [
                'code' => ['required', 'string', 'regex:/^[A-Z0-9_-]{1,40}$/', Rule::unique($model->getTable(), 'code')->where('establishment_id', $actor->establishment_id)->ignore($model->id)],
                'name' => ['required', 'string', 'max:120'], 'active' => ['required', 'boolean'],
                'reason' => ['required', 'string', 'min:5', 'max:500'],
            ];
            if ($kind === 'tables') {
                $rules['hall_id'] = ['required', 'integer', Rule::exists('halls', 'id')->where('establishment_id', $actor->establishment_id)];
                $rules['capacity'] = ['nullable', 'integer', 'min:1', 'max:1000'];
            }
            if ($kind === 'devices') {
                $rules['kind'] = ['required', Rule::in(['POS', 'KDS', 'TV', 'PRINT'])];
            }
            if ($kind === 'zones') {
                $rules['fee'] = ['required'];
            }
            if ($kind === 'locations') {
                $rules['kind'] = ['required', Rule::in(array_keys(StockLocation::KINDS))];
            }
            $valid = Validator::make($data, $rules)->validate();
            if ($kind === 'zones') {
                $valid['fee_cents'] = Money::cents($valid['fee'], 'fee');
                unset($valid['fee']);
            }
            if ($kind === 'halls' && ! $valid['active'] && $id && $model->tables()->where('active', true)->exists()) {
                throw ValidationException::withMessages(['active' => 'Desative ou transfira as mesas ativas antes de desativar o salão.']);
            }
            if ($kind === 'tables' && $valid['active'] && ! Hall::whereKey($valid['hall_id'])->where('active', true)->exists()) {
                throw ValidationException::withMessages(['hall_id' => 'Uma mesa ativa precisa de um salão ativo.']);
            }
            if ($kind === 'locations' && $id && ! $valid['active'] && (StockBalance::where('location_id', $model->id)->where('quantity', '<>', 0)->exists()
                || PurchaseOrder::where('location_id', $model->id)->whereIn('state', ['draft', 'submitted', 'approved'])->exists())) {
                throw ValidationException::withMessages(['active' => 'Transfira o stock e conclua as compras deste local antes de o desativar.']);
            }
            if ($kind === 'devices') {
                if ($valid['active'] && ! $model->credential_hash) {
                    throw ValidationException::withMessages(['active' => 'Emita uma credencial antes de ativar o dispositivo.']);
                }
                if ($model->credential_hash && $valid['kind'] !== $model->kind) {
                    throw ValidationException::withMessages(['kind' => 'Revogue a credencial antes de mudar o tipo.']);
                }
            }
            $before = $model->exists ? $this->snapshot($model) : [];
            unset($valid['reason']);
            $model->fill($valid);
            $model->establishment_id = $actor->establishment_id;
            $model->version = $id ? $model->version + 1 : 1;
            $model->save();
            Audit::entity($actor, $kind.($id ? '.updated' : '.created'), $kind, $model->id, $before, $this->snapshot($model), $data['reason']);

            return $model;
        });
    }

    public function credential(User $actor, int $id, string $operation, array $data): array
    {
        abort_unless($actor->fresh()->hasPermission('devices.manage'), 403);
        abort_unless(in_array($operation, ['issue', 'revoke'], true), 404);

        return DB::transaction(function () use ($actor, $id, $operation, $data) {
            Establishment::whereKey($actor->establishment_id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->fresh()->hasPermission('devices.manage'), 403);
            $device = $this->find($actor, 'devices', $id);
            $this->version($device, $data);
            $before = $this->snapshot($device);
            $secret = null;
            if ($operation === 'issue') {
                $secret = bin2hex(random_bytes(32));
                $device->credential_hash = hash('sha256', $secret);
                $device->credential_issued_at = now();
                $device->active = true;
            } else {
                $device->credential_hash = null;
                $device->credential_issued_at = null;
                $device->active = false;
            }
            $device->version++;
            $device->save();
            Audit::entity($actor, 'devices.credential_'.$operation, 'devices', $device->id, $before, $this->snapshot($device), $data['reason']);

            return ['device' => $device, 'secret' => $secret];
        });
    }

    public function settings(User $actor, array $data): Establishment
    {
        abort_unless($actor->fresh()->hasPermission('settings.manage'), 403);

        return DB::transaction(function () use ($actor, $data) {
            $establishment = Establishment::whereKey($actor->establishment_id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->fresh()->hasPermission('settings.manage'), 403);
            $this->version($establishment, $data);
            $valid = Validator::make($data, [
                'name' => ['required', 'string', 'max:160'], 'legal_name' => ['nullable', 'string', 'max:160'],
                'contact' => ['nullable', 'string', 'max:120'], 'address' => ['nullable', 'string', 'max:255'],
                'currency' => ['required', Rule::in(['MZN'])], 'timezone' => ['required', Rule::in(['Africa/Maputo'])],
                'reason' => ['required', 'string', 'min:5', 'max:500'],
            ])->validate();
            $before = $this->snapshot($establishment);
            unset($valid['reason']);
            $establishment->fill($valid);
            $establishment->version++;
            $establishment->save();
            Audit::entity($actor, 'settings.updated', 'establishment', $establishment->id, $before, $this->snapshot($establishment), $data['reason']);

            return $establishment;
        });
    }

    private function version(Model $model, array $data): void
    {
        Validator::make($data, ['version' => ['required', 'integer', 'min:1']])->validate();
        if ((int) ($data['version'] ?? 0) !== (int) $model->version) {
            throw ValidationException::withMessages(['version' => 'O registo mudou entretanto. Reabra o formulário para evitar substituir alterações recentes.']);
        }
    }

    private function snapshot(Model $model): array
    {
        return $model->only(['code', 'name', 'active', 'version', 'hall_id', 'capacity', 'kind', 'credential_issued_at', 'legal_name', 'contact', 'address', 'currency', 'timezone', 'fee_cents']);
    }
}
