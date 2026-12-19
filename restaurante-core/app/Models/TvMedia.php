<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** DEV-B: an image or video validated on upload and kept outside the public folder, named by its checksum. */
class TvMedia extends Model
{
    protected $table = 'tv_media';

    protected $guarded = ['id'];

    /** @var array<string, array{type: string, extension: string}> real file types accepted, by detected MIME type */
    public const TYPES = [
        'image/jpeg' => ['type' => 'image', 'extension' => 'jpg'],
        'image/png' => ['type' => 'image', 'extension' => 'png'],
        'image/webp' => ['type' => 'image', 'extension' => 'webp'],
        'video/mp4' => ['type' => 'video', 'extension' => 'mp4'],
        'video/webm' => ['type' => 'video', 'extension' => 'webm'],
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'size' => 'integer'];
    }

    public function path(): string
    {
        return 'tv/'.$this->checksum.'.'.$this->extension;
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
