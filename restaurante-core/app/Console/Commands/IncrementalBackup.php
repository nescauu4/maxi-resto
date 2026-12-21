<?php

namespace App\Console\Commands;

use App\Actions\Operations\Backups;
use Illuminate\Console\Command;
use Throwable;

class IncrementalBackup extends Command
{
    protected $signature = 'copia:incremental';

    protected $description = 'OPS-A: fecha o registo binário atual do MySQL e copia os registos fechados desde a última cópia completa.';

    public function handle(Backups $backups): int
    {
        $lock = Backups::lock('copias');
        if ($lock === null) {
            $this->error('Outra cópia está em curso. Tente daqui a pouco.');

            return self::FAILURE;
        }
        try {
            $run = $backups->incremental();
            $this->info('Cópia incremental verificada: '.count($run->files ?? []).' registo(s) binário(s) novo(s), até '.$run->binlog_file.'.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('A cópia incremental falhou: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            Backups::unlock($lock);
        }
    }
}
