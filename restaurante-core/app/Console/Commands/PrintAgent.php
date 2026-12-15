<?php

namespace App\Console\Commands;

use App\Actions\Printing\PrintQueue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class PrintAgent extends Command
{
    protected $signature = 'impressao:agente {--uma-vez : Processa a fila uma vez e termina} {--pausa=2 : Segundos entre verificações}';

    protected $description = 'DEV-A: serviço local de impressão. Envia as cópias em fila para as impressoras configuradas no ADM.';

    public function handle(PrintQueue $queue): int
    {
        $pause = max(1, min(30, (int) $this->option('pausa')));
        if (! $this->option('uma-vez')) {
            $this->info('Serviço de impressão a correr. Deixe esta janela aberta; Ctrl+C para parar.');
        }
        do {
            try {
                $summary = $queue->work();
                foreach (['sent' => 'enviadas', 'retry' => 'a tentar de novo', 'failed' => 'não saíram', 'uncertain' => 'com resultado incerto'] as $key => $label) {
                    if ($summary[$key] > 0) {
                        $this->line(now()->timezone(config('restaurant.timezone'))->format('H:i:s').' · '.$summary[$key].' '.$label);
                    }
                }
            } catch (Throwable $e) {
                Log::error('print.agent_failed', ['error' => $e->getMessage()]);
                $this->error('Erro no serviço de impressão: '.$e->getMessage());
            }
            if ($this->option('uma-vez')) {
                return self::SUCCESS;
            }
            sleep($pause);
        } while (true);
    }
}
