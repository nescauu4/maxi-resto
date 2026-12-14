<?php

namespace App\Actions\Pos;

use App\Models\Establishment;
use App\Models\User;
use App\Support\PosTerminal;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class ExecuteCommand
{
    public function run(User $actor, ?PosTerminal $terminal, string $permission, string $name, array $data, Closure $effect): array
    {
        Validator::make($data, ['command_key' => ['required', 'uuid']])->validate();
        $payload = $data;
        unset($payload['command_key'], $payload['_token'], $payload['_method'], $payload['manager_password'], $payload['current_password']);
        $payload['terminal_id'] = $terminal?->id;
        $this->sort($payload);
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $terminal, $permission, $name, $data, $hash, $effect) {
            // The first POS increment serializes writes within each restaurant. All locks follow this order.
            Establishment::whereKey($actor->establishment_id)->lockForUpdate()->firstOrFail();
            $actor = $actor->fresh();
            abort_unless($actor->hasPermission($permission) && ! $actor->must_change_password, 403);
            $terminal?->resolve($actor);
            $prior = DB::table('pos_commands')->where('establishment_id', $actor->establishment_id)
                ->where('actor_id', $actor->id)->where('command_key', $data['command_key'])->first();
            if ($prior) {
                abort_unless($prior->name === $name && hash_equals($prior->payload_hash, $hash), 409, 'Esta tentativa já foi usada com outros dados. Reveja a operação.');

                return json_decode($prior->result, true, flags: JSON_THROW_ON_ERROR);
            }
            $command = DB::table('pos_commands')->insertGetId([
                'establishment_id' => $actor->establishment_id, 'actor_id' => $actor->id,
                'command_key' => $data['command_key'], 'name' => $name, 'payload_hash' => $hash, 'created_at' => now(),
            ]);
            $result = $effect($command);
            $approval = DB::table('pos_approvals')->where('command_id', $command)->first();
            if ($approval) {
                $result['approval_id'] = $approval->id;
                $result['approver_id'] = $approval->approver_id;
                $result['self_approved'] = (bool) $approval->self_approved;
                $result['reason'] = $approval->reason;
            }
            DB::table('pos_commands')->where('id', $command)->update(['result' => json_encode($result, JSON_THROW_ON_ERROR)]);
            DB::table('audit_events')->insert([
                'establishment_id' => $actor->establishment_id, 'actor_id' => $actor->id, 'action' => $name,
                'target_type' => $result['type'], 'target_id' => $result['id'], 'created_at' => now(),
                'context' => json_encode(['command_id' => $command, 'terminal_id' => $terminal?->id, 'before' => $result['before'] ?? [], 'after' => array_diff_key($result, ['before' => true])], JSON_THROW_ON_ERROR),
            ]);

            return $result;
        }, 3);
    }

    public static function version(object $record, array $data): void
    {
        Validator::make($data, ['version' => ['required', 'integer', 'min:1']])->validate();
        abort_unless((int) $record->version === (int) $data['version'], 409, 'Este registo mudou. Atualize a página e reveja os valores.');
    }

    private function sort(array &$data): void
    {
        ksort($data);
        foreach ($data as &$value) {
            if (is_array($value)) {
                $this->sort($value);
            }
        }
    }
}
