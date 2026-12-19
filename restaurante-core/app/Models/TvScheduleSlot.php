<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** DEV-B: daily time window (local time) in which a TV plays another playlist. */
class TvScheduleSlot extends Model
{
    protected $table = 'tv_schedule_slots';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['start_minute' => 'integer', 'end_minute' => 'integer'];
    }

    public function playlist()
    {
        return $this->belongsTo(TvPlaylist::class, 'playlist_id');
    }

    public static function clock(int $minute): string
    {
        return str_pad((string) intdiv($minute, 60), 2, '0', STR_PAD_LEFT).':'.str_pad((string) ($minute % 60), 2, '0', STR_PAD_LEFT);
    }
}
