<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DEV-A: how the local print service reaches one printer (a PRINT device) and how it lays out the paper. */
class PrinterSetting extends Model
{
    public const CONNECTIONS = ['network' => 'Rede (IP e porta, normalmente 9100)', 'share' => 'Impressora partilhada no Windows (\\\\computador\\nome)'];

    public const COLUMNS = [32 => '58 mm · 32 colunas', 42 => '80 mm · 42 colunas', 48 => '80 mm · 48 colunas'];

    public const ENCODINGS = ['cp860' => 'Português (CP860)', 'cp858' => 'Europa ocidental (CP858)', 'ascii' => 'Sem acentos'];

    /** Where the drawer cable's coil is wired; pin 2 is the usual one. */
    public const DRAWER_PINS = [2 => 'Sim, no pino 2 (o habitual)', 5 => 'Sim, no pino 5'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['columns' => 'integer', 'cut' => 'boolean', 'kitchen_auto' => 'boolean', 'drawer_pin' => 'integer', 'version' => 'integer'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
