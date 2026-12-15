<?php

namespace App\Actions\Printing;

use App\Models\PrinterSetting;

/** DEV-A: delivers bytes to a printer and says how many it accepted (0 = nothing reached it). */
interface PrintTransport
{
    /** @return array{written: int, error: ?string} */
    public function send(PrinterSetting $setting, string $bytes): array;
}
