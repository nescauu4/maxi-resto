<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** DEV-B: immutable manifest published to one TV; the next publication replaces it as a whole. */
class TvPublication extends Model
{
    protected $table = 'tv_publications';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['number' => 'integer', 'published_at' => 'datetime', 'replaced_at' => 'datetime'];
    }

    /** The manifest is kept as the exact JSON its checksum was computed on. */
    public function data(): array
    {
        return json_decode($this->manifest, true, 64, JSON_THROW_ON_ERROR);
    }

    public function publisher()
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
