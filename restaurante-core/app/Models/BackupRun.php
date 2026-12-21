<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** OPS-A: one full copy (database dump, files and manifest) or one incremental copy of closed binary logs. */
class BackupRun extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['bytes' => 'integer', 'binlog_position' => 'integer', 'files' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
