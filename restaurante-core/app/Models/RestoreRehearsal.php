<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** OPS-A / TS-56: an isolated restore of a copy into the rehearsal database, with its checks and measured times. */
class RestoreRehearsal extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['checks' => 'array', 'duration_seconds' => 'integer', 'data_loss_seconds' => 'integer', 'target_at' => 'datetime',
            'restored_until' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function backupRun()
    {
        return $this->belongsTo(BackupRun::class);
    }
}
