<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Audit
{
    public static function entity(User $actor, string $action, string $type, int $id, array $before, array $after, string $reason): void
    {
        $fields = array_flip(['code', 'name', 'username', 'active', 'version', 'hall_id', 'capacity', 'kind', 'credential_issued_at', 'legal_name', 'contact', 'address', 'currency', 'timezone', 'title', 'type', 'number', 'checksum', 'playlist', 'start', 'end', 'duration_seconds', 'position', 'default_playlist', 'nuit', 'charges_vat', 'vat_note', 'default_rate', 'authorization', 'enabled', 'rate']);
        DB::table('audit_events')->insert([
            'establishment_id' => $actor->establishment_id, 'actor_id' => $actor->id, 'action' => $action,
            'target_type' => $type, 'target_id' => $id, 'created_at' => now(),
            'context' => json_encode(['before' => array_intersect_key($before, $fields), 'after' => array_intersect_key($after, $fields), 'reason' => $reason], JSON_THROW_ON_ERROR),
        ]);
    }

    public static function record(?User $actor, string $action, ?User $target = null, array $context = [], ?int $establishmentId = null): void
    {
        $safe = array_intersect_key($context, array_flip(['reason', 'roles_before', 'roles_after', 'permissions_before', 'permissions_after', 'active_before', 'active_after', 'source']));
        DB::table('audit_events')->insert([
            'establishment_id' => $establishmentId ?? $actor?->establishment_id ?? $target?->establishment_id,
            'actor_id' => $actor?->id, 'action' => $action, 'target_type' => $target ? 'user' : null, 'target_id' => $target?->id,
            'context' => json_encode($safe, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}
