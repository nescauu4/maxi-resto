<?php

namespace App\Support;

use App\Models\Establishment;

/** Rehearsal until the clean base starts the real operation (DEC-026); the screens show «Modo ensaio» meanwhile. */
final class OperatingMode
{
    public static function rehearsing(): bool
    {
        $establishment = auth()->user()?->establishment_id;

        return Establishment::when($establishment, fn ($query) => $query->whereKey($establishment))->orderBy('id')->value('live_at') === null;
    }
}
