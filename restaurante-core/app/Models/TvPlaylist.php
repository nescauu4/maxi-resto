<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** DEV-B: ordered list of images, videos and menu screens; TVs only see it once it is published to them. */
class TvPlaylist extends Model
{
    protected $table = 'tv_playlists';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }

    public function items()
    {
        return $this->hasMany(TvPlaylistItem::class, 'playlist_id')->orderBy('position')->orderBy('id');
    }
}
