<?php

namespace App\Actions\Mvl;

use App\Models\Establishment;
use App\Models\QrSession;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Table QR codes (MVL-02): an opaque random token per table, issued, renewed or revoked in the ADM. Renewing or revoking
 * ends the sessions that staff has not confirmed yet, so a photographed old QR stops working; confirmed sessions of
 * customers at the table continue.
 */
final class TableQr
{
    public function __construct(private Customer $customer) {}

    public function issue(User $actor, int $id, array $data): RestaurantTable
    {
        return $this->change($actor, $id, $data, 'tables.qr_issued', function (RestaurantTable $table) use ($actor) {
            $token = bin2hex(random_bytes(24));
            $table->qr_token = $token;
            $table->qr_token_hash = hash('sha256', $token);
            $table->qr_issued_at = now();
            $table->qr_issued_by = $actor->id;
        });
    }

    public function revoke(User $actor, int $id, array $data): RestaurantTable
    {
        return $this->change($actor, $id, $data, 'tables.qr_revoked', function (RestaurantTable $table) {
            abort_unless($table->qr_token_hash, 409, 'Esta mesa não tem código QR emitido.');
            $table->qr_token = null;
            $table->qr_token_hash = null;
            $table->qr_issued_at = null;
            $table->qr_issued_by = null;
        });
    }

    private function change(User $actor, int $id, array $data, string $action, callable $apply): RestaurantTable
    {
        Validator::make($data, ['reason' => ['required', 'string', 'min:5', 'max:500'], 'version' => ['required', 'integer', 'min:1']])->validate();

        return DB::transaction(function () use ($actor, $id, $data, $action, $apply) {
            Establishment::whereKey($actor->establishment_id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->fresh()->hasPermission('settings.manage'), 403);
            $table = RestaurantTable::where('establishment_id', $actor->establishment_id)->lockForUpdate()->findOrFail($id);
            abort_unless((int) $data['version'] === (int) $table->version, 409, 'A mesa mudou entretanto. Atualize a página.');
            $before = $table->qr_issued_at?->toIso8601String();
            $apply($table);
            $table->version++;
            $table->save();
            $ended = QrSession::where('restaurant_table_id', $table->id)->whereNull('closed_at')->whereNull('service_account_id')->get();
            foreach ($ended as $session) {
                $this->customer->close($session, 'qr_renewed');
            }
            DB::table('audit_events')->insert(['establishment_id' => $actor->establishment_id, 'actor_id' => $actor->id, 'action' => $action,
                'target_type' => 'restaurant_tables', 'target_id' => $table->id, 'created_at' => now(),
                'context' => json_encode(['before' => ['qr_issued_at' => $before], 'after' => ['qr_issued_at' => $table->qr_issued_at?->toIso8601String(), 'version' => $table->version],
                    'sessions_ended' => $ended->count(), 'reason' => $data['reason']], JSON_THROW_ON_ERROR)]);

            return $table;
        });
    }
}
