<?php

namespace App\Support;

use App\Models\Device;
use App\Models\User;

final readonly class PosTerminal
{
    public function __construct(public int $id, public string $fingerprint) {}

    public function resolve(User $actor): Device
    {
        $device = Device::where('establishment_id', $actor->establishment_id)->find($this->id);
        abort_unless($device && $device->active && $device->kind === 'POS' && $device->credential_hash
            && hash_equals($device->credential_hash, $this->fingerprint), 403, 'Terminal inválido. Volte a vincular uma credencial ativa.');

        return $device;
    }
}
