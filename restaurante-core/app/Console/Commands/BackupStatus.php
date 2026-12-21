<?php

namespace App\Console\Commands;

use App\Actions\Operations\Backups;
use Illuminate\Console\Command;

class BackupStatus extends Command
{
    protected $signature = 'copia:estado';

    protected $description = 'OPS-A: mostra as cópias verificadas, o último ensaio de restauro e os alertas (o mesmo que o Diagnóstico do ADM).';

    public function handle(Backups $backups): int
    {
        $status = $backups->status();
        $zone = config('restaurant.timezone');
        $this->line('Pasta de cópias: '.$status['path'].($status['free_gb'] !== null ? ' · '.$status['free_gb'].' GB livres' : ''));
        $this->line('Última cópia completa: '.($status['full'] ? $status['full']->started_at->timezone($zone)->format('d/m/Y H:i').' · '.$status['full']->folder : 'nenhuma'));
        $this->line('Última cópia incremental: '.($status['incremental'] ? $status['incremental']->started_at->timezone($zone)->format('d/m/Y H:i') : 'nenhuma'));
        $rehearsal = $status['rehearsal'];
        $this->line('Último ensaio de restauro: '.($rehearsal ? $rehearsal->started_at->timezone($zone)->format('d/m/Y H:i').' · '.($rehearsal->state === 'passed' ? 'aprovado' : 'falhou') : 'nenhum'));
        $copies = $backups->copies();
        $this->line(count($copies).' cópia(s) completa(s) na pasta'.($copies ? ': '.implode(', ', array_column($copies, 'folder')) : '').'.');
        foreach ($status['alerts'] as [$level, $message]) {
            $level === 'danger' ? $this->error($message) : $this->warn($message);
        }

        return collect($status['alerts'])->contains(fn (array $alert) => $alert[0] === 'danger') ? self::FAILURE : self::SUCCESS;
    }
}
