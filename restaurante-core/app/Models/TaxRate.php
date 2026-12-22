<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** IVA rate set by the administrator (PR-16). The percentage never changes: a new rate replaces it. */
class TaxRate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_bp' => 'integer', 'active' => 'boolean'];
    }

    /** Rate in basis points as people write it, e.g. 1600 → "16%", 550 → "5,5%". */
    public static function percent(int $basisPoints): string
    {
        return rtrim(rtrim(number_format($basisPoints / 100, 2, ',', ''), '0'), ',').'%';
    }

    /** Name with the percentage, unless the name already says it. */
    public static function label(string $name, int $basisPoints): string
    {
        $percent = self::percent($basisPoints);

        return str_contains($name, $percent) ? $name : $name.' ('.$percent.')';
    }
}
