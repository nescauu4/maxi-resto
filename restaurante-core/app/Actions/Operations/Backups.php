<?php

namespace App\Actions\Operations;

use App\Models\BackupRun;
use App\Models\RestoreRehearsal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * OPS-A copies (doc 16): a daily consistent full copy (database dump, files and a manifest written last, after
 * everything was verified) plus incremental copies of the closed binary logs every 15 minutes. The folder on disk
 * is the truth for a restore; the backup_runs table only feeds the ADM evidence.
 *
 * Layout: <path>/<Ymd-His>-completa/{base.sql.gz, manifesto.json}, <path>/ficheiros/<ab>/<sha256> (files stored
 * once by content), <path>/binlogs/<name> with <name>.json, <path>/ensaios/ (rehearsal reports).
 */
class Backups
{
    public const FORMAT = 1;

    private const DISKS = ['local', 'public'];

    public function __construct(private MysqlTools $mysql) {}

    public function path(string ...$parts): string
    {
        return rtrim((string) config('backup.path'), '\\/').($parts ? DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $parts) : '');
    }

    public function full(): BackupRun
    {
        File::ensureDirectoryExists($this->path());
        $this->ensureSpace();
        $name = now()->timezone(config('restaurant.timezone'))->format('Ymd-His').'-completa';
        $directory = $this->path($name);
        $run = BackupRun::create(['kind' => 'full', 'state' => 'running', 'folder' => $name, 'started_at' => now()]);
        try {
            File::ensureDirectoryExists($directory);
            $withPosition = $this->mysql->canCopyBinlogs();
            $snapshot = now();
            $plain = $directory.DIRECTORY_SEPARATOR.'base.sql';
            $this->mysql->run('mysqldump', ['--single-transaction', '--quick', '--routines', '--triggers', '--events', '--hex-blob', '--no-tablespaces',
                '--set-gtid-purged=OFF', '--default-character-set=utf8mb4', $withPosition ? '--source-data=2' : null, '--result-file='.$plain, $this->mysql->database()]);
            $position = $this->position($plain);
            if ($withPosition && $position === null) {
                throw new RuntimeException('A cópia não indica a posição nos registos binários.');
            }
            $dump = $this->compress($plain, $directory.DIRECTORY_SEPARATOR.'base.sql.gz');
            $this->verifyDump($directory.DIRECTORY_SEPARATOR.'base.sql.gz', $dump['sha256']);
            $files = $this->copyFiles();
            $manifest = ['format' => self::FORMAT, 'kind' => 'full', 'created_at' => now()->toIso8601String(), 'snapshot_at' => $snapshot->toIso8601String(),
                'database' => $this->mysql->database(), 'mysql_version' => (string) $this->mysql->connection()->selectOne('SELECT VERSION() AS v')->v,
                'binlog' => $position, 'migrations' => DB::table('migrations')->orderBy('id')->pluck('migration')->all(),
                'app_key_fingerprint' => self::keyFingerprint(), 'dump' => ['file' => 'base.sql.gz'] + $dump, 'files' => $files];
            $this->writeJson($directory.DIRECTORY_SEPARATOR.'manifesto.json', $manifest);
            $run->update(['state' => 'verified', 'bytes' => $dump['bytes'] + array_sum(array_column($files, 'bytes')), 'finished_at' => now(),
                'binlog_file' => $position['file'] ?? null, 'binlog_position' => $position['position'] ?? null]);
            Log::info('backup.full', ['folder' => $name]);

            return $run;
        } catch (Throwable $e) {
            $run->update(['state' => 'failed', 'error' => Str::limit($e->getMessage(), 2000), 'finished_at' => now()]);
            Log::error('backup.full_failed', ['folder' => $name, 'error' => $e->getMessage()]);
            throw $e;
        } finally {
            @unlink($directory.DIRECTORY_SEPARATOR.'base.sql');
        }
    }

    /** Close the current binary log and copy every closed one the newest full copy needs that is not copied yet. */
    public function incremental(): BackupRun
    {
        if (! $this->mysql->binlogEnabled()) {
            throw new RuntimeException('Os registos binários do MySQL estão desligados: só há cópias completas.');
        }
        if (! $this->mysql->canCopyBinlogs()) {
            throw new RuntimeException('O utilizador de cópias não pode ler os registos binários. Execute scripts\\preparar-copias.ps1.');
        }
        $base = collect($this->copies())->last(fn (array $copy) => $copy['manifest']['binlog'] !== null);
        if ($base === null) {
            throw new RuntimeException('Ainda não há cópia completa com posição nos registos binários. Faça primeiro copia:criar.');
        }
        $run = BackupRun::create(['kind' => 'incremental', 'state' => 'running', 'started_at' => now()]);
        try {
            $connection = $this->mysql->connection();
            $connection->statement('FLUSH BINARY LOGS');
            $logs = collect($connection->select('SHOW BINARY LOGS'))->mapWithKeys(fn ($row) => [$row->Log_name => (int) $row->File_size]);
            $logs->pop();
            $from = self::number($base['manifest']['binlog']['file']);
            $copied = collect($this->binlogs())->keyBy('name');
            $wanted = $logs->filter(fn (int $size, string $name) => self::number($name) >= $from)->sortKeys();
            $numbers = $wanted->keys()->merge($copied->keys())->map(fn (string $name) => self::number($name))->filter(fn (int $n) => $n >= $from)->unique()->sort()->values();
            if ($numbers->isEmpty() || $numbers->first() !== $from || $numbers->last() - $from + 1 !== $numbers->count()) {
                throw new RuntimeException('Falta um registo binário desde a última cópia completa. Faça uma cópia completa nova (copia:criar).');
            }
            File::ensureDirectoryExists($this->path('binlogs'));
            $new = [];
            foreach ($wanted as $name => $size) {
                if (($copied[$name]['size'] ?? null) === $size && is_file($this->path('binlogs', $name))) {
                    continue;
                }
                $new[] = $this->copyBinlog($name, $size);
            }
            $run->update(['state' => 'verified', 'files' => array_column($new, 'name'), 'bytes' => array_sum(array_column($new, 'size')),
                'binlog_file' => $wanted->keys()->last(), 'finished_at' => now()]);

            return $run;
        } catch (Throwable $e) {
            $run->update(['state' => 'failed', 'error' => Str::limit($e->getMessage(), 2000), 'finished_at' => now()]);
            Log::error('backup.incremental_failed', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * What the scheduled task runs every 15 minutes: the daily full copy when due, the incremental copy and the
     * rotation. Nothing runs twice at the same time.
     *
     * @return array{done: list<string>, errors: list<string>}
     */
    public function automatic(): array
    {
        $lock = self::lock('copias');
        if ($lock === null) {
            return ['done' => ['Outra cópia está em curso; nada feito.'], 'errors' => []];
        }
        $done = [];
        $errors = [];
        try {
            if ($this->fullDue()) {
                try {
                    $done[] = 'Cópia completa verificada: '.$this->full()->folder;
                } catch (Throwable $e) {
                    $errors[] = 'Cópia completa falhou: '.$e->getMessage();
                }
            }
            try {
                if ($this->mysql->canCopyBinlogs() && collect($this->copies())->contains(fn (array $copy) => $copy['manifest']['binlog'] !== null)) {
                    $run = $this->incremental();
                    $done[] = 'Cópia incremental verificada: '.count($run->files ?? []).' registo(s) binário(s).';
                }
            } catch (Throwable $e) {
                $errors[] = 'Cópia incremental falhou: '.$e->getMessage();
            }
            $removed = $this->rotate();
            if ($removed) {
                $done[] = 'Rotação: '.implode(', ', $removed).' removida(s).';
            }
        } finally {
            self::unlock($lock);
            $this->mysql->disconnect();
        }

        return ['done' => $done, 'errors' => $errors];
    }

    public function fullDue(): bool
    {
        $last = collect($this->copies())->last();
        if ($last === null) {
            return true;
        }
        $zone = config('restaurant.timezone');
        $taken = CarbonImmutable::parse($last['manifest']['snapshot_at']);
        $now = now()->timezone($zone);

        return $taken->lt(now()->subHours((int) config('backup.alert_full_hours') - 2))
            || ($taken->timezone($zone)->toDateString() < $now->toDateString() && $now->hour >= (int) config('backup.full_hour'));
    }

    /**
     * Keep the newest copy of each of the last days and weeks (7 and 4 by default), never the newest copy less.
     * Unfinished folders older than a day, unreferenced files and binary logs older than every kept copy go too.
     *
     * @return list<string> removed folders
     */
    public function rotate(): array
    {
        $rehearsal = self::lock('ensaio');
        if ($rehearsal === null) {
            return [];
        }
        try {
            $zone = config('restaurant.timezone');
            $copies = array_reverse($this->copies());
            $keep = [];
            foreach (['Y-m-d' => (int) config('backup.keep_daily'), 'o-W' => (int) config('backup.keep_weekly')] as $format => $limit) {
                $periods = [];
                foreach ($copies as $copy) {
                    $period = CarbonImmutable::parse($copy['manifest']['snapshot_at'])->timezone($zone)->format($format);
                    if (! isset($periods[$period]) && count($periods) < $limit) {
                        $periods[$period] = true;
                        $keep[$copy['folder']] = $copy;
                    }
                }
            }
            if ($copies) {
                $keep[$copies[0]['folder']] = $copies[0];
            }
            $removed = [];
            foreach (File::directories($this->path()) as $directory) {
                $folder = basename($directory);
                if (! preg_match('/^\d{8}-\d{6}-completa$/', $folder) || isset($keep[$folder])) {
                    continue;
                }
                $finished = is_file($directory.DIRECTORY_SEPARATOR.'manifesto.json');
                if ($finished || filemtime($directory) < time() - 86400) {
                    File::deleteDirectory($directory);
                    BackupRun::where('kind', 'full')->where('folder', $folder)->where('state', '!=', 'running')->update(['state' => 'removed']);
                    $removed[] = $folder;
                }
            }
            $referenced = [];
            foreach ($keep as $copy) {
                foreach ($copy['manifest']['files'] as $file) {
                    $referenced[$file['sha256']] = true;
                }
            }
            foreach (is_dir($this->path('ficheiros')) ? File::allFiles($this->path('ficheiros')) : [] as $blob) {
                if (! isset($referenced[$blob->getFilename()]) && $blob->getMTime() < time() - 3600) {
                    @unlink($blob->getPathname());
                }
            }
            $starts = collect($keep)->map(fn (array $copy) => $copy['manifest']['binlog']['file'] ?? null)->filter();
            if ($starts->isNotEmpty() && $starts->count() === count($keep)) {
                $oldest = $starts->map(fn (string $name) => self::number($name))->min();
                foreach ($this->binlogs() as $binlog) {
                    if (self::number($binlog['name']) < $oldest) {
                        @unlink($this->path('binlogs', $binlog['name']));
                        @unlink($this->path('binlogs', $binlog['name'].'.json'));
                    }
                }
            }

            return $removed;
        } finally {
            self::unlock($rehearsal);
        }
    }

    /**
     * Finished full copies on disk, oldest first. A folder counts only once its manifest exists, which is written
     * after the dump and the files were verified.
     *
     * @return list<array{folder: string, directory: string, manifest: array<string, mixed>}>
     */
    public function copies(): array
    {
        $copies = [];
        foreach (is_dir($this->path()) ? File::directories($this->path()) : [] as $directory) {
            $file = $directory.DIRECTORY_SEPARATOR.'manifesto.json';
            if (preg_match('/^\d{8}-\d{6}-completa$/', basename($directory)) && is_file($file)) {
                $manifest = json_decode((string) file_get_contents($file), true);
                if (is_array($manifest) && ($manifest['format'] ?? null) === self::FORMAT) {
                    $copies[] = ['folder' => basename($directory), 'directory' => $directory, 'manifest' => $manifest];
                }
            }
        }
        usort($copies, fn (array $a, array $b) => strcmp($a['folder'], $b['folder']));

        return $copies;
    }

    /** @return list<array{name: string, size: int, sha256: string, copied_at: string}> copied binary logs, in order */
    public function binlogs(): array
    {
        $logs = [];
        foreach (is_dir($this->path('binlogs')) ? glob($this->path('binlogs', '*.json')) ?: [] : [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && isset($data['name'], $data['size'], $data['sha256'], $data['copied_at'])) {
                $logs[] = $data;
            }
        }
        usort($logs, fn (array $a, array $b) => self::number($a['name']) <=> self::number($b['name']));

        return $logs;
    }

    /** Where a copied file is kept: once per content, whatever copies refer to it. */
    public function blob(string $sha256): string
    {
        return $this->path('ficheiros', substr($sha256, 0, 2), $sha256);
    }

    /**
     * ADM-06 evidence: the newest verified copies, failures after them, the last rehearsal, space and alerts.
     * Read only: the panel never starts a copy or a restore.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $full = BackupRun::where('kind', 'full')->whereIn('state', ['verified', 'removed'])->latest('started_at')->first();
        $incremental = BackupRun::where('kind', 'incremental')->where('state', 'verified')->latest('started_at')->first();
        $failures = collect(['full' => $full, 'incremental' => $incremental])->map(fn (?BackupRun $success, string $kind) => BackupRun::where('kind', $kind)
            ->where('state', 'failed')->when($success, fn ($query) => $query->where('started_at', '>', $success->started_at))->latest('started_at')->first())
            ->filter()->sortByDesc('started_at')->values();
        $rehearsal = RestoreRehearsal::with('user')->whereIn('state', ['passed', 'failed'])->latest('started_at')->first();
        $path = $this->path();
        $exists = is_dir($path);
        $free = $exists ? @disk_free_space($path) : false;
        $deviceOf = fn (string $p) => ($stat = @stat($p)) ? $stat['dev'] : null;
        $sameDisk = $exists && $deviceOf($path) !== null && $deviceOf($path) === $deviceOf(base_path());
        try {
            $binlog = $this->mysql->binlogEnabled() && $this->mysql->canCopyBinlogs();
        } catch (Throwable) {
            $binlog = false;
        }
        $alerts = [];
        if ($full === null) {
            $alerts[] = ['danger', 'Ainda não existe nenhuma cópia completa verificada.'];
        } elseif ($full->started_at->lt(now()->subHours((int) config('backup.alert_full_hours')))) {
            $alerts[] = ['danger', 'A última cópia completa verificada tem mais de '.config('backup.alert_full_hours').' horas.'];
        }
        if (! $binlog) {
            $alerts[] = ['warning', 'Sem cópias incrementais: em caso de avaria pode perder-se até um dia de registos. Execute scripts\\preparar-copias.ps1.'];
        } elseif ($full !== null && ($incremental === null || $incremental->started_at->lt(now()->subMinutes((int) config('backup.alert_incremental_minutes'))))) {
            $alerts[] = ['warning', 'A última cópia incremental tem mais de '.config('backup.alert_incremental_minutes').' minutos. Confirme a tarefa agendada.'];
        }
        if ($failures->isNotEmpty()) {
            $alerts[] = ['danger', 'A última tentativa de cópia falhou: '.Str::limit((string) $failures->first()->error, 300)];
        }
        if (! $exists) {
            $alerts[] = ['warning', 'A pasta de cópias não existe ou não está acessível.'];
        } elseif ($free !== false && $full !== null && $free < 2 * $full->bytes) {
            $alerts[] = ['warning', 'Pouco espaço livre na pasta de cópias.'];
        }
        if ($sameDisk) {
            $alerts[] = ['warning', 'As cópias estão no mesmo disco do servidor: uma avaria do disco perde ambos. Use um disco externo ou partilha (BACKUP_PATH).'];
        }
        if ($rehearsal === null) {
            $alerts[] = ['warning', 'Ainda não houve ensaio de restauro: a cópia não está provada.'];
        } elseif ($rehearsal->state === 'failed') {
            $alerts[] = ['danger', 'O último ensaio de restauro falhou.'];
        } elseif ($rehearsal->started_at->lt(now()->subDays((int) config('backup.alert_rehearsal_days')))) {
            $alerts[] = ['warning', 'O último ensaio de restauro tem mais de '.config('backup.alert_rehearsal_days').' dias.'];
        }

        return ['full' => $full, 'incremental' => $incremental, 'failures' => $failures, 'rehearsal' => $rehearsal, 'path' => $path, 'exists' => $exists,
            'free_gb' => $free === false ? null : round($free / 1024 ** 3, 1), 'same_disk' => $sameDisk, 'binlog' => $binlog, 'alerts' => $alerts];
    }

    public static function keyFingerprint(): string
    {
        return substr(hash('sha256', (string) config('app.key')), 0, 16);
    }

    public static function number(string $binlog): int
    {
        return preg_match('/\.(\d+)$/', $binlog, $match) ? (int) $match[1] : -1;
    }

    /** @return resource|null */
    public static function lock(string $name)
    {
        $handle = fopen(storage_path('framework'.DIRECTORY_SEPARATOR.$name.'.lock'), 'c');
        if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
            if ($handle) {
                fclose($handle);
            }

            return null;
        }

        return $handle;
    }

    /** @param  resource  $handle */
    public static function unlock($handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /** @param  array<string, mixed>  $data */
    public function writeJson(string $file, array $data): void
    {
        file_put_contents($file.'.parcial', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        rename($file.'.parcial', $file);
    }

    private function ensureSpace(): void
    {
        $last = BackupRun::where('kind', 'full')->where('state', 'verified')->latest('started_at')->value('bytes') ?? 0;
        $free = @disk_free_space($this->path());
        if ($free !== false && $free < max(2 * $last, 100 * 1024 ** 2)) {
            throw new RuntimeException('Espaço livre insuficiente na pasta de cópias ('.round($free / 1024 ** 2).' MB).');
        }
    }

    /** @return array{file: string, position: int}|null */
    private function position(string $dump): ?array
    {
        $head = (string) file_get_contents($dump, false, null, 0, 65536);

        return preg_match("/(?:MASTER|SOURCE)_LOG_FILE='([^']+)',\s*(?:MASTER|SOURCE)_LOG_POS=(\d+)/", $head, $match)
            ? ['file' => $match[1], 'position' => (int) $match[2]] : null;
    }

    /** @return array{bytes: int, sha256: string} */
    private function compress(string $plain, string $target): array
    {
        $in = fopen($plain, 'rb');
        $out = gzopen($target, 'wb6');
        if ($in === false || $out === false) {
            throw new RuntimeException('Não foi possível comprimir a cópia.');
        }
        while (! feof($in)) {
            if (gzwrite($out, (string) fread($in, 1 << 20)) === false) {
                throw new RuntimeException('Falha a escrever a cópia comprimida.');
            }
        }
        fclose($in);
        gzclose($out);

        return ['bytes' => (int) filesize($target), 'sha256' => hash_file('sha256', $target)];
    }

    /** The compressed dump reads to the end and ends with mysqldump's completion line. */
    public function verifyDump(string $file, string $sha256): void
    {
        if (! is_file($file) || ! hash_equals($sha256, hash_file('sha256', $file))) {
            throw new RuntimeException('A cópia da base de dados não corresponde ao manifesto.');
        }
        $gz = gzopen($file, 'rb');
        $tail = '';
        while (! gzeof($gz)) {
            $chunk = gzread($gz, 1 << 20);
            if ($chunk === false) {
                throw new RuntimeException('A cópia da base de dados está danificada.');
            }
            $tail = substr($tail.$chunk, -512);
        }
        gzclose($gz);
        if (! str_contains($tail, '-- Dump completed')) {
            throw new RuntimeException('A cópia da base de dados está incompleta.');
        }
    }

    /**
     * Files of the application disks (TV media and others), each stored once by content and checked after copying.
     *
     * @return list<array{path: string, bytes: int, sha256: string}>
     */
    private function copyFiles(): array
    {
        $files = [];
        $backups = realpath($this->path()) ?: $this->path();
        foreach (self::DISKS as $disk) {
            $root = Storage::disk($disk)->path('');
            if (! is_dir($root)) {
                continue;
            }
            foreach (File::allFiles($root, true) as $file) {
                $source = $file->getPathname();
                if ($file->getFilename() === '.gitignore' || str_starts_with(realpath($source) ?: $source, $backups)) {
                    continue;
                }
                $temporary = $this->path('ficheiros', '.parcial-'.Str::random(12));
                File::ensureDirectoryExists(dirname($temporary));
                if (! @copy($source, $temporary)) {
                    throw new RuntimeException('Não foi possível copiar '.$file->getRelativePathname().'.');
                }
                $sha256 = hash_file('sha256', $temporary);
                $blob = $this->blob($sha256);
                File::ensureDirectoryExists(dirname($blob));
                is_file($blob) ? unlink($temporary) : rename($temporary, $blob);
                $files[] = ['path' => $disk.'/'.str_replace('\\', '/', $file->getRelativePathname()), 'bytes' => (int) filesize($blob), 'sha256' => $sha256];
            }
        }

        return $files;
    }

    /** @return array{name: string, size: int, sha256: string, copied_at: string} */
    private function copyBinlog(string $name, int $size): array
    {
        $prefix = $this->path('binlogs', '.parcial-');
        $partial = $prefix.$name;
        @unlink($partial);
        $this->mysql->run('mysqlbinlog', ['--read-from-remote-server', '--raw', '--result-file='.$prefix, $name]);
        if (! is_file($partial) || filesize($partial) !== $size) {
            @unlink($partial);
            throw new RuntimeException("O registo binário $name não foi copiado por inteiro.");
        }
        rename($partial, $this->path('binlogs', $name));
        $data = ['name' => $name, 'size' => $size, 'sha256' => hash_file('sha256', $this->path('binlogs', $name)), 'copied_at' => now()->toIso8601String()];
        $this->writeJson($this->path('binlogs', $name.'.json'), $data);

        return $data;
    }
}
