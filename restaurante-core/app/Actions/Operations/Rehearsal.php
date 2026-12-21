<?php

namespace App\Actions\Operations;

use App\Models\BackupRun;
use App\Models\PrintJob;
use App\Models\RestoreRehearsal;
use App\Models\User;
use App\Support\Audit;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * TS-56: restore a copy, optionally up to a chosen moment, into the isolated rehearsal database and prove it:
 * checksums, migrations, foreign keys, sale and stock totals, ledgers compared with the operational database and
 * the last references, with the time taken (RTO) and the data that would be lost (RPO).
 *
 * The rehearsal database is never served by the application, so nothing restored can print or call external
 * services. The operational database is only read. Rehearsal writes stay out of the binary log when the backup
 * user may, so a later rehearsal never replays them.
 */
class Rehearsal
{
    /** Append-only records compared with the operational database: table => summed column. */
    private const LEDGERS = ['audit_events' => null, 'sale_lines' => 'total_cents', 'payment_attempts' => 'amount_cents',
        'cash_movements' => 'amount_cents', 'stock_movements' => 'quantity'];

    /** Last references reported: table => time column. */
    private const REFERENCES = ['sales' => ['confirmed_at', 'Última venda'], 'payment_attempts' => ['created_at', 'Último pagamento'],
        'stock_movements' => ['created_at', 'Último movimento de stock'], 'audit_events' => ['created_at', 'Último registo de auditoria']];

    /** @var list<array{key: string, label: string, level: string, detail: string}> */
    private array $checks = [];

    public function __construct(private MysqlTools $mysql, private Backups $backups) {}

    public function run(User $user, ?CarbonImmutable $target = null, ?string $folder = null, bool $keep = false): RestoreRehearsal
    {
        $database = $this->mysql->rehearsalDatabase();
        if ($target !== null && $target->isFuture()) {
            throw new RuntimeException('O ponto de restauro não pode estar no futuro.');
        }
        // Held before choosing, so the rotation cannot remove the chosen copy meanwhile.
        $lock = Backups::lock('ensaio');
        if ($lock === null) {
            throw new RuntimeException('Já está a decorrer outro ensaio de restauro.');
        }
        try {
            $copy = $this->choose($folder, $target);
        } catch (Throwable $e) {
            Backups::unlock($lock);
            throw $e;
        }
        $this->checks = [];
        $clock = microtime(true);
        $record = RestoreRehearsal::create(['backup_folder' => $copy['folder'], 'user_id' => $user->id, 'state' => 'running', 'target_at' => $target,
            'backup_run_id' => BackupRun::where('kind', 'full')->where('folder', $copy['folder'])->value('id'), 'started_at' => now()]);
        $work = $this->backups->path('ensaios', '.trabalho-'.$record->id);
        $error = null;
        try {
            File::ensureDirectoryExists($work);
            $manifest = $copy['manifest'];
            $chain = $this->verifyCopy($copy, $target);
            $this->recreate($database);
            $this->mysql->run('mysql', ['--default-character-set=utf8mb4', $this->skipBinlog(), $database], input: $this->gzipChunks($copy['directory'].DIRECTORY_SEPARATOR.'base.sql.gz'));
            $applied = $chain ? $this->applyBinlogs($manifest, $chain, $target, $database, $work) : ['last_event' => null, 'cut' => false, 'files' => 0];
            $coverage = $chain ? CarbonImmutable::parse(end($chain)['copied_at']) : CarbonImmutable::parse($manifest['snapshot_at']);
            $restored = $chain && $applied['last_event'] !== null ? CarbonImmutable::createFromTimestamp($applied['last_event']) : CarbonImmutable::parse($manifest['snapshot_at']);
            if ($target !== null && $applied['cut']) {
                $coverage = $target;
            }
            $this->add('binlogs', 'Registos binários aplicados', 'info', $chain
                ? $applied['files'].' registo(s) desde a cópia de '.$this->local($manifest['snapshot_at']).($applied['cut'] ? ', parados no ponto escolhido' : '')
                : ($manifest['binlog'] === null ? 'A cópia não tem posição binária: restauro só até ao momento da cópia.' : 'Nenhum registo posterior à cópia.'));
            $this->verifyDatabase($this->mysql->connection($database), $manifest);
            if ($keep) {
                $this->extractFiles($manifest, $this->backups->path('ensaios', 'ficheiros-'.$record->id));
            }
            $duration = (int) round(microtime(true) - $clock);
            $loss = max(0, (int) $coverage->diffInSeconds($target ?? CarbonImmutable::parse($record->started_at), false));
            $this->add('tempo', 'Tempo de restauro (RTO)', $duration <= 60 * (int) config('backup.rto_minutes') ? 'ok' : 'warning',
                $this->duration($duration).' · objetivo '.config('backup.rto_minutes').' minutos');
            $this->add('perda', 'Dados que se perderiam (RPO)', $loss <= 60 * (int) config('backup.rpo_minutes') ? 'ok' : 'warning',
                $this->duration($loss).' · cópia cobre até '.$this->local($coverage).' · objetivo '.config('backup.rpo_minutes').' minutos');
            $record->fill(['restored_until' => $restored, 'duration_seconds' => $duration, 'data_loss_seconds' => $loss]);
        } catch (Throwable $e) {
            $error = $e->getMessage();
            $this->add('erro', 'Restauro interrompido', 'failed', Str::limit($error, 1000));
        } finally {
            if (! $keep) {
                $this->drop($database);
            }
            File::deleteDirectory($work);
            Backups::unlock($lock);
        }
        $passed = $error === null && collect($this->checks)->doesntContain('level', 'failed');
        $record->fill(['state' => $passed ? 'passed' : 'failed', 'checks' => $this->checks, 'error' => $error === null ? null : Str::limit($error, 2000),
            'finished_at' => now(), 'duration_seconds' => $record->duration_seconds ?? (int) round(microtime(true) - $clock)]);
        $record->report_path = $this->report($record, $user, $database, $keep);
        $record->save();
        Audit::record($user, 'operations.restore_rehearsal', null, ['reason' => ($passed ? 'Ensaio aprovado' : 'Ensaio falhou').' · cópia '.$copy['folder']
            .($target ? ' até '.$this->local($target) : ''), 'source' => 'cli'], $user->establishment_id);
        $this->mysql->disconnect();

        return $record;
    }

    /** @return array{folder: string, directory: string, manifest: array<string, mixed>} */
    private function choose(?string $folder, ?CarbonImmutable $target): array
    {
        $copies = collect($this->backups->copies());
        if ($folder !== null) {
            $copy = $copies->firstWhere('folder', $folder);
            if ($copy === null) {
                throw new RuntimeException("A cópia $folder não existe ou não está completa.");
            }
            if ($target !== null && CarbonImmutable::parse($copy['manifest']['snapshot_at'])->gt($target)) {
                throw new RuntimeException('Essa cópia é posterior ao ponto escolhido.');
            }

            return $copy;
        }
        $copy = $target === null ? $copies->last() : $copies->last(fn (array $c) => CarbonImmutable::parse($c['manifest']['snapshot_at'])->lte($target));
        if ($copy === null) {
            throw new RuntimeException($target === null ? 'Não existe nenhuma cópia completa verificada.' : 'Não existe cópia completa anterior ao ponto escolhido.');
        }

        return $copy;
    }

    /**
     * Checksums of the dump, of every file and of the binary logs after the copy, which must follow each other.
     *
     * @param  array{folder: string, directory: string, manifest: array<string, mixed>}  $copy
     * @return list<array{name: string, size: int, sha256: string, copied_at: string}>
     */
    private function verifyCopy(array $copy, ?CarbonImmutable $target): array
    {
        $manifest = $copy['manifest'];
        $this->backups->verifyDump($copy['directory'].DIRECTORY_SEPARATOR.$manifest['dump']['file'], $manifest['dump']['sha256']);
        $bad = collect($manifest['files'])->filter(fn (array $file) => ! is_file($this->backups->blob($file['sha256']))
            || ! hash_equals($file['sha256'], hash_file('sha256', $this->backups->blob($file['sha256']))));
        $this->add('ficheiros', 'Integridade da cópia', $bad->isEmpty() ? 'ok' : 'failed', $bad->isEmpty()
            ? 'Base de dados e '.count($manifest['files']).' ficheiro(s) conferem com o manifesto.'
            : $bad->count().' ficheiro(s) em falta ou alterados: '.$bad->pluck('path')->take(5)->implode(', '));
        if ($manifest['binlog'] === null) {
            return [];
        }
        $from = Backups::number($manifest['binlog']['file']);
        $chain = [];
        foreach ($this->backups->binlogs() as $binlog) {
            $number = Backups::number($binlog['name']);
            if ($number < $from) {
                continue;
            }
            if ($number !== $from + count($chain)) {
                break;
            }
            $path = $this->backups->path('binlogs', $binlog['name']);
            if (! is_file($path) || filesize($path) !== $binlog['size'] || ! hash_equals($binlog['sha256'], hash_file('sha256', $path))) {
                throw new RuntimeException("O registo binário {$binlog['name']} não confere com a sua soma de verificação.");
            }
            $chain[] = $binlog;
            if ($target !== null && CarbonImmutable::parse($binlog['copied_at'])->gte($target)) {
                break;
            }
        }

        return $chain;
    }

    private function recreate(string $database): void
    {
        $connection = $this->outsideBinlog();
        $connection->statement("DROP DATABASE IF EXISTS `$database`");
        $connection->statement("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    private function drop(string $database): void
    {
        try {
            DB::purge('copias_ensaio');
            $this->outsideBinlog()->statement("DROP DATABASE IF EXISTS `$database`");
        } catch (Throwable) {
            // The result stands; a leftover rehearsal database is recreated by the next rehearsal.
        }
    }

    private function outsideBinlog(): Connection
    {
        $connection = $this->mysql->connection();
        if ($this->mysql->canSkipBinlog()) {
            $connection->statement('SET SESSION sql_log_bin = 0');
        }

        return $connection;
    }

    private function skipBinlog(): ?string
    {
        return $this->mysql->canSkipBinlog() ? '--init-command=SET SESSION sql_log_bin=0' : null;
    }

    /**
     * Replay the copied binary logs from the copy's position, renamed to the rehearsal database, stopping before
     * the first transaction at or after the target. Refused when the logs already hold rehearsal writes.
     *
     * @param  array<string, mixed>  $manifest
     * @param  list<array{name: string, size: int, sha256: string, copied_at: string}>  $chain
     * @return array{last_event: int|null, cut: bool, files: int}
     */
    private function applyBinlogs(array $manifest, array $chain, ?CarbonImmutable $target, string $database, string $work): array
    {
        if (! $this->mysql->canApplyBinlogs()) {
            throw new RuntimeException('O utilizador de cópias não pode aplicar registos binários. Execute scripts\\preparar-copias.ps1.');
        }
        $files = array_map(fn (array $binlog) => $this->backups->path('binlogs', $binlog['name']), $chain);
        $start = '--start-position='.$manifest['binlog']['position'];
        $guard = $work.DIRECTORY_SEPARATOR.'guarda.sql';
        $this->mysql->run('mysqlbinlog', ['--database='.$database, $start, '--result-file='.$guard, ...$files], connects: false);
        if ($this->scan($guard, null)['events'] > 0) {
            throw new RuntimeException("Os registos binários contêm escritas na base $database. Escolha outro nome em BACKUP_REHEARSAL_DATABASE.");
        }
        $last = null;
        $cut = null;
        foreach ($files as $index => $file) {
            $decoded = $work.DIRECTORY_SEPARATOR.'leitura.sql';
            $this->mysql->run('mysqlbinlog', ['--database='.$manifest['database'], $index === 0 ? $start : null, '--result-file='.$decoded, $file], connects: false);
            $scan = $this->scan($decoded, $target?->getTimestamp());
            $last = $scan['last'] ?? $last;
            if ($scan['cut'] !== null) {
                $cut = [$index, $scan['cut']];
                break;
            }
        }
        $used = $cut === null ? $files : array_slice($files, 0, $cut[0] + 1);
        if ($cut !== null && $cut[0] === 0 && $cut[1] <= $manifest['binlog']['position']) {
            return ['last_event' => null, 'cut' => true, 'files' => 0];
        }
        $replay = $work.DIRECTORY_SEPARATOR.'repor.sql';
        $this->mysql->run('mysqlbinlog', ['--skip-gtids', '--rewrite-db='.$manifest['database'].'->'.$database, '--database='.$database, $start,
            $cut === null ? null : '--stop-position='.$cut[1], '--result-file='.$replay, ...$used], connects: false);
        $this->mysql->run('mysql', ['--default-character-set=utf8mb4', $this->skipBinlog(), $database], input: $this->fileChunks($replay));

        return ['last_event' => $last, 'cut' => $cut !== null, 'files' => count($used)];
    }

    /**
     * Read decoded binary log text: event positions ("# at N"), transaction times ("SET TIMESTAMP=") and real
     * content (row events or statements other than BEGIN/COMMIT, which mysqlbinlog keeps even when filtered).
     *
     * @return array{events: int, last: int|null, cut: int|null}
     */
    private function scan(string $decoded, ?int $target): array
    {
        $handle = fopen($decoded, 'rb');
        $at = null;
        $time = null;
        $statement = false;
        $events = 0;
        $last = null;
        while ($handle && ($line = fgets($handle)) !== false) {
            if (str_starts_with($line, '# at ')) {
                $at = (int) substr($line, 5);
                $statement = false;
            } elseif (str_starts_with($line, 'SET TIMESTAMP=')) {
                $time = (int) substr($line, 14);
                $statement = true;
                if ($target !== null && $time >= $target && $at !== null) {
                    fclose($handle);

                    return ['events' => $events, 'last' => $last, 'cut' => $at];
                }
            } elseif (str_contains($line, 'Table_map: ')) {
                $events++;
                $last = $time;
            } elseif ($statement && ! preg_match('~^(SET |use |/\*|#|DELIMITER|\s*$)~i', $line)) {
                $statement = false;
                if (! in_array(strtoupper(trim(str_replace('/*!*/;', '', $line))), ['BEGIN', 'COMMIT', 'ROLLBACK', 'XA START', 'XA END'], true)) {
                    $events++;
                    $last = $time;
                }
            }
        }
        if ($handle) {
            fclose($handle);
        }

        return ['events' => $events, 'last' => $last, 'cut' => null];
    }

    /** @param  array<string, mixed>  $manifest */
    private function verifyDatabase(Connection $restored, array $manifest): void
    {
        $migrations = $restored->table('migrations')->pluck('migration')->all();
        $code = collect(File::files(database_path('migrations')))->map(fn ($file) => $file->getFilenameWithoutExtension())->all();
        $missing = array_diff($code, $migrations);
        $unknown = array_diff($migrations, $code);
        $level = array_diff($manifest['migrations'], $migrations) || $unknown ? 'failed' : ($missing ? 'warning' : 'ok');
        $this->add('migracoes', 'Estrutura da base (migrações)', $level, match (true) {
            $level === 'failed' => $unknown ? 'A cópia é de uma versão mais recente do sistema: '.implode(', ', array_slice($unknown, 0, 3)) : 'Faltam migrações registadas no manifesto.',
            $missing !== [] => count($migrations).' migrações; '.count($missing).' do código atual ainda não aplicadas (num restauro real: php artisan migrate).',
            default => count($migrations).' migrações, iguais às do código.',
        });

        $orphans = [];
        $keys = $restored->select('SELECT CONSTRAINT_NAME AS name, TABLE_NAME AS child, REFERENCED_TABLE_NAME AS parent, COLUMN_NAME AS col, REFERENCED_COLUMN_NAME AS ref
            FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION');
        foreach (collect($keys)->groupBy(fn ($key) => $key->child.'.'.$key->name) as $name => $columns) {
            $first = $columns->first();
            $present = $columns->map(fn ($c) => "c.`$c->col` IS NOT NULL")->implode(' AND ');
            $match = $columns->map(fn ($c) => "p.`$c->ref` = c.`$c->col`")->implode(' AND ');
            $count = (int) $restored->selectOne("SELECT COUNT(*) AS n FROM `$first->child` c WHERE $present AND NOT EXISTS (SELECT 1 FROM `$first->parent` p WHERE $match)")->n;
            if ($count > 0) {
                $orphans[] = "$name ($count)";
            }
        }
        $this->add('chaves', 'Referências entre tabelas', $orphans ? 'failed' : 'ok', $orphans
            ? 'Registos sem o registo a que se referem: '.implode(', ', array_slice($orphans, 0, 5))
            : count(collect($keys)->unique(fn ($key) => $key->child.'.'.$key->name)).' chaves estrangeiras sem registos órfãos.');

        $sales = $restored->selectOne('SELECT COUNT(*) AS total, SUM(s.total_cents <> COALESCE(l.cents, 0)) AS bad, COALESCE(SUM(s.total_cents), 0) AS cents
            FROM sales s LEFT JOIN (SELECT sale_id, SUM(total_cents) AS cents FROM sale_lines GROUP BY sale_id) l ON l.sale_id = s.id');
        $this->add('vendas', 'Totais das vendas', (int) $sales->bad === 0 ? 'ok' : 'failed', (int) $sales->bad === 0
            ? $sales->total.' venda(s) · '.number_format($sales->cents / 100, 2, ',', ' ').' MZN · cada total igual à soma das linhas.'
            : $sales->bad.' venda(s) com total diferente da soma das linhas.');

        $stock = $restored->selectOne('SELECT COUNT(*) AS total, SUM(b.quantity <> COALESCE(m.quantity, 0)) AS bad FROM stock_balances b LEFT JOIN
            (SELECT product_id, location_id, lot_id, SUM(quantity) AS quantity FROM stock_movements GROUP BY product_id, location_id, lot_id) m
            ON m.product_id = b.product_id AND m.location_id = b.location_id AND m.lot_id <=> b.lot_id');
        $this->add('stock', 'Saldos de stock', (int) $stock->bad === 0 ? 'ok' : 'failed', (int) $stock->bad === 0
            ? $stock->total.' saldo(s) iguais à soma dos movimentos.' : $stock->bad.' saldo(s) diferentes da soma dos movimentos.');

        $this->compare($restored);
        $this->references($restored);

        $token = $restored->table('restaurant_tables')->whereNotNull('qr_token')->value('qr_token');
        $sameKey = $manifest['app_key_fingerprint'] === Backups::keyFingerprint();
        $readable = $token === null ? $sameKey : rescue(fn () => Crypt::decryptString($token) !== '', false, false);
        $this->add('chave', 'Chave da aplicação (APP_KEY)', $readable ? 'ok' : ($token === null ? 'warning' : 'failed'), $readable
            ? 'A chave atual lê os dados cifrados da cópia.'
            : 'A cópia foi feita com outra APP_KEY: sem a chave original, os códigos QR das mesas ficam ilegíveis.');

        $open = $restored->table('print_jobs')->whereIn('state', PrintJob::OPEN)->count();
        $this->add('impressao', 'Impressão e serviços externos', 'info', ($open > 0 ? "$open cópia(s) por imprimir na base restaurada, não enviadas: " : '')
            .'a base de ensaio não está ligada ao serviço de impressão nem a serviços externos.'.($open > 0 ? ' Num restauro real, reveja-as antes de arrancar a impressão.' : ''));
    }

    /** Append-only records up to the last restored one must be the same in the operational database. */
    private function compare(Connection $restored): void
    {
        $source = DB::connection();
        $differences = [];
        $compared = 0;
        foreach (self::LEDGERS as $table => $column) {
            $max = $restored->table($table)->max('id');
            if ($max === null) {
                continue;
            }
            $sum = $column === null ? '0' : "COALESCE(SUM(`$column`), 0)";
            $read = fn (Connection $db) => $db->selectOne("SELECT COUNT(*) AS n, $sum AS s FROM `$table` WHERE id <= ?", [$max]);
            [$a, $b] = [$read($restored), $read($source)];
            $compared++;
            if ((int) $a->n !== (int) $b->n || ! BigDecimal::of((string) $a->s)->isEqualTo((string) $b->s)) {
                $differences[] = "$table (cópia {$a->n}, em funcionamento {$b->n})";
            }
        }
        $this->add('comparacao', 'Comparação com a base em funcionamento', $differences ? 'failed' : 'ok', $differences
            ? 'Registos diferentes: '.implode(', ', $differences)
            : ($compared ? "$compared tabela(s) de registos iguais até ao último restaurado (auditoria, linhas de venda, pagamentos, caixa, stock)." : 'Sem registos para comparar.'));
    }

    private function references(Connection $restored): void
    {
        $source = DB::connection();
        $parts = [];
        foreach (self::REFERENCES as $table => [$column, $label]) {
            $row = $restored->table($table)->orderByDesc('id')->first(['id', $column]);
            $after = $source->table($table)->where('id', '>', $row->id ?? 0)->count();
            $parts[] = $label.': '.($row ? '#'.$row->id.' de '.$this->local($row->{$column}) : 'nenhum').($after ? " · $after posterior(es) em funcionamento" : '');
        }
        $this->add('referencias', 'Últimas referências restauradas', 'info', implode('; ', $parts).'.');
    }

    /** @param  array<string, mixed>  $manifest */
    private function extractFiles(array $manifest, string $target): void
    {
        foreach ($manifest['files'] as $file) {
            $path = $target.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $file['path']);
            File::ensureDirectoryExists(dirname($path));
            copy($this->backups->blob($file['sha256']), $path);
        }
    }

    private function report(RestoreRehearsal $record, User $user, string $database, bool $keep): string
    {
        $name = now()->timezone(config('restaurant.timezone'))->format('Ymd-His').'-ensaio-'.$record->id;
        File::ensureDirectoryExists($this->backups->path('ensaios'));
        $lines = ['Ensaio de restauro n.º '.$record->id.' — '.($record->state === 'passed' ? 'APROVADO' : 'FALHOU'),
            'Responsável: '.$user->name.' ('.$user->username.')', 'Cópia: '.$record->backup_folder,
            'Ponto escolhido: '.($record->target_at ? $this->local($record->target_at) : 'o mais recente disponível'),
            'Início: '.$this->local($record->started_at).' · Fim: '.$this->local($record->finished_at),
            'Base de ensaio: '.$database.($keep ? ' (mantida para análise)' : ' (removida no fim)'), ''];
        foreach ($record->checks as $check) {
            $lines[] = '['.['ok' => 'OK', 'warning' => 'ATENÇÃO', 'failed' => 'FALHOU', 'info' => 'INFO'][$check['level']].'] '.$check['label'].': '.$check['detail'];
        }
        file_put_contents($this->backups->path('ensaios', $name.'.txt'), implode(PHP_EOL, $lines).PHP_EOL);
        $this->backups->writeJson($this->backups->path('ensaios', $name.'.json'), ['id' => $record->id, 'state' => $record->state,
            'responsible' => $user->username, 'copy' => $record->backup_folder, 'target_at' => $record->target_at?->toIso8601String(),
            'restored_until' => $record->restored_until?->toIso8601String(), 'duration_seconds' => $record->duration_seconds,
            'data_loss_seconds' => $record->data_loss_seconds, 'checks' => $record->checks, 'error' => $record->error]);

        return 'ensaios/'.$name.'.txt';
    }

    private function add(string $key, string $label, string $level, string $detail): void
    {
        $this->checks[] = compact('key', 'label', 'level', 'detail');
    }

    private function local(mixed $time): string
    {
        return CarbonImmutable::parse($time)->timezone(config('restaurant.timezone'))->format('d/m/Y H:i:s');
    }

    private function duration(int $seconds): string
    {
        return $seconds < 60 ? "$seconds s" : intdiv($seconds, 60).' min '.($seconds % 60).' s';
    }

    /** @return \Generator<int, string> */
    private function gzipChunks(string $file): \Generator
    {
        $gz = gzopen($file, 'rb');
        while (! gzeof($gz)) {
            yield (string) gzread($gz, 1 << 20);
        }
        gzclose($gz);
    }

    /** @return \Generator<int, string> */
    private function fileChunks(string $file): \Generator
    {
        $handle = fopen($file, 'rb');
        while (! feof($handle)) {
            yield (string) fread($handle, 1 << 20);
        }
        fclose($handle);
    }
}
