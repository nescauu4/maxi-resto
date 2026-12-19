<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** DEV-B: what each TV plays when no schedule slot applies, and the last signal its player sent. */
class TvScreen extends Model
{
    protected $table = 'tv_screens';

    protected $guarded = ['id'];

    /** A player asks for its manifest every 30 seconds; two minutes without it means the TV is not connected. */
    public const ONLINE_SECONDS = 120;

    protected function casts(): array
    {
        return ['version' => 'integer', 'acknowledged_number' => 'integer', 'acknowledged_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    public function device()
    {
        return $this->belongsTo(Device::class);
    }

    public function defaultPlaylist()
    {
        return $this->belongsTo(TvPlaylist::class, 'default_playlist_id');
    }

    public function online(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subSeconds(self::ONLINE_SECONDS));
    }
}
