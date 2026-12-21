<?php

namespace App\Console\Commands;

use App\Actions\Operations\Rehearsal;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Throwable;

class RehearseRestore extends Command
{
    protected $signature = 'copia:ensaiar
        {--utilizador= : Utilizador do ADM com a permissão de recuperação; pede a palavra-passe}
        {--ate= : Ponto de restauro, hora de Maputo (AAAA-MM-DD HH:MM); sem ele, o mais recente}
        {--copia= : Pasta da cópia completa; sem ela, a mais recente anterior ao ponto}
        {--manter : Mantém a base de ensaio e extrai os ficheiros, para análise ou restauro real}';

    protected $description = 'OPS-A / TS-56: restaura uma cópia na base de ensaio isolada, verifica-a e mede o tempo e a perda de dados.';

    public function handle(Rehearsal $rehearsal): int
    {
        $username = (string) $this->option('utilizador');
        $user = $username === '' ? null : User::where('username', $username)->first();
        $password = $user ? (string) $this->secret('Palavra-passe de '.$username) : '';
        if (! $user || ! $user->active || $user->must_change_password || ! Hash::check($password, $user->password) || ! $user->hasPermission('operations.restore')) {
            if ($user) {
                Audit::record($user, 'operations.restore_rehearsal_denied', null, ['reason' => 'Reautenticação ou permissão recusada', 'source' => 'cli']);
            }
            $this->error('Recusado: indique --utilizador com a permissão «Executar recuperação operacional» e a palavra-passe correta.');

            return self::FAILURE;
        }
        try {
            $target = $this->option('ate') ? CarbonImmutable::parse((string) $this->option('ate'), config('restaurant.timezone'))->utc() : null;
        } catch (Throwable) {
            $this->error('Ponto de restauro inválido. Use AAAA-MM-DD HH:MM (hora de Maputo).');

            return self::FAILURE;
        }
        $this->info('A restaurar na base de ensaio '.config('backup.rehearsal_database').'. A base em funcionamento só é lida.');
        try {
            $record = $rehearsal->run($user, $target, $this->option('copia') ?: null, (bool) $this->option('manter'));
        } catch (Throwable $e) {
            $this->error('Ensaio não iniciado: '.$e->getMessage());

            return self::FAILURE;
        }
        foreach ($record->checks as $check) {
            $line = '['.['ok' => 'OK', 'warning' => 'ATENÇÃO', 'failed' => 'FALHOU', 'info' => 'INFO'][$check['level']].'] '.$check['label'].': '.$check['detail'];
            match ($check['level']) {
                'failed' => $this->error($line),
                'warning' => $this->warn($line),
                default => $this->line($line),
            };
        }
        $record->state === 'passed' ? $this->info('Ensaio aprovado.') : $this->error('Ensaio falhou.');
        $this->line('Relatório: '.$record->report_path);

        return $record->state === 'passed' ? self::SUCCESS : self::FAILURE;
    }
}
