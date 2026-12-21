<?php

namespace App\Actions\Operations;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * OPS-A: access to the MySQL client tools (mysqldump, mysql, mysqlbinlog) and to the database with the backup user.
 * Passwords reach the tools only through a temporary option file readable by this user, never on the command line.
 */
class MysqlTools
{
    /** @var array<string, bool>|null */
    private ?array $privileges = null;

    public function database(): string
    {
        return (string) config('database.connections.mysql.database');
    }

    /** The only database a rehearsal may drop and recreate. */
    public function rehearsalDatabase(): string
    {
        $name = (string) config('backup.rehearsal_database');
        if (! preg_match('/^[A-Za-z0-9_]{1,50}_ensaio$/', $name) || $name === $this->database()) {
            throw new RuntimeException('A base de ensaio tem de terminar em "_ensaio" e ser diferente da base em funcionamento.');
        }

        return $name;
    }

    public function binary(string $tool): string
    {
        $directory = (string) config('backup.mysql_bin');
        if ($directory === '') {
            $found = glob(dirname(base_path()).'/.tools/mysql-*/bin', GLOB_ONLYDIR) ?: [];
            $directory = (string) (end($found) ?: '');
        }
        $executable = $tool.(PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
        if ($directory === '') {
            return $executable;
        }
        $path = rtrim($directory, '\\/').DIRECTORY_SEPARATOR.$executable;
        if (! is_file($path)) {
            throw new RuntimeException("Não encontrei $executable em $directory. Confirme BACKUP_MYSQL_BIN.");
        }

        return $path;
    }

    /** A connection with the backup user, to the operational database or to another one (the rehearsal). */
    public function connection(?string $database = null): Connection
    {
        $name = $database === null ? 'copias' : 'copias_ensaio';
        $config = array_merge(config('database.connections.mysql'), ['username' => $this->username(), 'password' => $this->password(),
            'database' => $database ?? $this->database()]);
        if (config("database.connections.$name") !== $config) {
            config(["database.connections.$name" => $config]);
            DB::purge($name);
        }

        return DB::connection($name);
    }

    public function disconnect(): void
    {
        DB::purge('copias');
        DB::purge('copias_ensaio');
    }

    public function binlogEnabled(): bool
    {
        return (int) $this->connection()->selectOne('SELECT @@log_bin AS enabled')->enabled === 1;
    }

    /** Copying binary logs needs RELOAD (to close the current one) and replication access to read them. */
    public function canCopyBinlogs(): bool
    {
        return $this->binlogEnabled() && $this->has('RELOAD') && $this->has('REPLICATION CLIENT') && $this->has('REPLICATION SLAVE');
    }

    /** Rehearsal writes stay out of the binary log, so they are never replayed into a later rehearsal. */
    public function canSkipBinlog(): bool
    {
        return $this->has('SESSION_VARIABLES_ADMIN') || $this->has('SYSTEM_VARIABLES_ADMIN');
    }

    public function canApplyBinlogs(): bool
    {
        return $this->has('REPLICATION_APPLIER') || $this->has('BINLOG_ADMIN');
    }

    public function has(string $privilege): bool
    {
        if ($this->privileges === null) {
            $global = collect($this->connection()->select('SHOW GRANTS'))->map(fn ($row) => (string) array_values((array) $row)[0])
                ->filter(fn (string $grant) => str_contains($grant, ' ON *.* '))->implode(' ');
            $this->privileges = ['ALL' => str_contains($global, 'ALL PRIVILEGES') || preg_match('/\bSUPER\b/', $global) === 1];
            foreach (['RELOAD', 'REPLICATION CLIENT', 'REPLICATION SLAVE', 'SESSION_VARIABLES_ADMIN', 'SYSTEM_VARIABLES_ADMIN', 'REPLICATION_APPLIER', 'BINLOG_ADMIN'] as $name) {
                $this->privileges[$name] = preg_match('/\b'.$name.'\b/', $global) === 1;
            }
        }

        return $this->privileges['ALL'] || ($this->privileges[$privilege] ?? false);
    }

    /**
     * Run a MySQL tool. With $connects the backup credentials go in a temporary option file, which must be the first
     * argument. Input may be a generator, so large dumps are streamed instead of loaded into memory.
     *
     * @param  list<string|null>  $arguments
     */
    public function run(string $tool, array $arguments, bool $connects = true, ?iterable $input = null): string
    {
        $options = $connects ? $this->optionsFile() : null;
        try {
            $command = array_values(array_filter([$this->binary($tool), $options ? '--defaults-extra-file='.$options : null, ...$arguments], fn ($value) => $value !== null));
            $pending = Process::timeout(4 * 3600);
            if ($input !== null) {
                $pending = $pending->input($input);
            }
            $result = $pending->run($command);
            if ($result->failed()) {
                $message = trim($result->errorOutput()) ?: trim($result->output());
                throw new RuntimeException("$tool terminou com erro: ".mb_substr($message, 0, 1500));
            }

            return $result->output();
        } finally {
            if ($options) {
                @unlink($options);
            }
        }
    }

    private function optionsFile(): string
    {
        $config = config('database.connections.mysql');
        $quote = fn (string $value) => '"'.addcslashes($value, '\\"').'"';
        $path = tempnam(sys_get_temp_dir(), 'copia');
        if ($path === false) {
            throw new RuntimeException('Não foi possível criar o ficheiro temporário de ligação ao MySQL.');
        }
        chmod($path, 0600);
        file_put_contents($path, "[client]\nuser=".$quote($this->username())."\npassword=".$quote($this->password())
            ."\nhost=".$quote((string) $config['host'])."\nport=".(int) $config['port']."\n");

        return $path;
    }

    private function username(): string
    {
        return (string) (config('backup.username') ?: config('database.connections.mysql.username'));
    }

    private function password(): string
    {
        return (string) (config('backup.username') ? config('backup.password') : config('database.connections.mysql.password'));
    }
}
