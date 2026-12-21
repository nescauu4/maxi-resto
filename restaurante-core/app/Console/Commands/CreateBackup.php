<?php

namespace App\Console\Commands;

use App\Actions\Operations\Backups;
use Illuminate\Console\Command;
use Throwable;

class CreateBackup extends Command
{
    protected $signature = 'copia:criar';

    protected $description = 'OPS-A: cópia completa verificada (base de dados, ficheiros e manifesto) na pasta de cópias.';

    public function handle(Backups $backups): int
    {
        $lock = Backups::lock('copias');
        if ($lock === null) {
            $this->error('Outra cópia está em curso. Tente daqui a pouco.');

            return self::FAILURE;
        }
        try {
            $run = $backups->full();
            $this->info('Cópia completa verificada: '.$backups->path($run->folder));
            $this->line(number_format($run->bytes / 1024 ** 2, 1, ',', ' ').' MB'.($run->binlog_file ? " · posição binária $run->binlog_file:$run->binlog_position" : ' · sem posição binária (só cópias completas)'));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('A cópia falhou: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            Backups::unlock($lock);
        }
    }
}
