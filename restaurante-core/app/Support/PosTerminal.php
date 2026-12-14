<?php

namespace App\Support;

use App\Models\Device;
use App\Models\User;

final readonly class PosTerminal
{
    /** @param  'POS'|'KDS'  $kind */
    public function __construct(public int $id, public string $fingerprint, public string $kind = 'POS') {}

    public function resolve(User $actor): Device
    {
        $device = Device::where('establishment_id', $actor->establishment_id)->find($this->id);
        abort_unless($device && $device->active && $device->kind === $this->kind && $device->credential_hash
            && hash_equals($device->credential_hash, $this->fingerprint), 403, $this->kind === 'KDS' ? 'Ecrã de cozinha inválido. Volte a vincular uma credencial ativa.' : 'Terminal inválido. Volte a vincular uma credencial ativa.');

        return $device;
    }
}
