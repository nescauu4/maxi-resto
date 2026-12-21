<?php

namespace App\Console\Commands;

use App\Actions\Operations\Backups;
use Illuminate\Console\Command;

class AutomaticBackup extends Command
{
    protected $signature = 'copia:automatica';

    protected $description = 'OPS-A: corre a cada 15 minutos pela tarefa agendada — cópia completa diária, cópia incremental e rotação.';

    public function handle(Backups $backups): int
    {
        $result = $backups->automatic();
        $time = now()->timezone(config('restaurant.timezone'))->format('d/m/Y H:i');
        foreach ($result['done'] as $line) {
            $this->line("$time · $line");
        }
        foreach ($result['errors'] as $line) {
            $this->error("$time · $line");
        }

        return $result['errors'] ? self::FAILURE : self::SUCCESS;
    }
}
