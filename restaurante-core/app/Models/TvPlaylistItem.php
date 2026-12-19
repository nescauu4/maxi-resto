<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TvPlaylistItem extends Model
{
    protected $table = 'tv_playlist_items';

    protected $guarded = ['id'];

    public const TYPES = ['image' => 'Imagem', 'video' => 'Vídeo', 'menu' => 'Menu de preços'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'duration_seconds' => 'integer'];
    }

    public function media()
    {
        return $this->belongsTo(TvMedia::class, 'media_id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }
}
