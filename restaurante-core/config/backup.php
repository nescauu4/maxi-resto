<?php

/*
 * OPS-A copies and restore rehearsals (doc 16, DEC-022). Credentials of the backup MySQL user live only in .env,
 * written by scripts/preparar-copias.ps1; without them the application's own database user is used, which only
 * allows full copies without binary-log position.
 */
return [
    // Folder for copies. Prefer an external disk or a network share: a copy on the server's own disk is lost with it.
    'path' => env('BACKUP_PATH') ?: dirname(base_path()).DIRECTORY_SEPARATOR.'backups',
    // Folder with mysqldump, mysql and mysqlbinlog. Empty: the portable MySQL under .tools, otherwise the PATH.
    'mysql_bin' => (string) env('BACKUP_MYSQL_BIN', ''),
    'username' => env('BACKUP_DB_USERNAME'),
    'password' => env('BACKUP_DB_PASSWORD'),
    // Restores are rehearsed only here; the name must end in "_ensaio" and differ from the operational database.
    'rehearsal_database' => env('BACKUP_REHEARSAL_DATABASE') ?: env('DB_DATABASE', 'restaurante').'_ensaio',
    // Hour (Africa/Maputo) after which the daily full copy is made, preferably while the restaurant is closed.
    'full_hour' => (int) env('BACKUP_FULL_HOUR', 4),
    'keep_daily' => (int) env('BACKUP_KEEP_DAILY', 7),
    'keep_weekly' => (int) env('BACKUP_KEEP_WEEKLY', 4),
    // Panel alerts (ADM-06) and targets from doc 16: RPO 15 minutes, RTO 2 hours.
    'alert_full_hours' => 26,
    'alert_incremental_minutes' => 30,
    'alert_rehearsal_days' => 30,
    'rpo_minutes' => 15,
    'rto_minutes' => 120,
];
