<?php

namespace App\Console\Commands;

use App\Actions\Operations\Backups;
use App\Actions\Operations\CleanBase;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class CleanBaseCommand extends Command
{
    private const WORD = 'LIMPAR';

    protected $signature = 'base:limpar';

    protected $description = 'Apaga os dados do ensaio, depois de uma cópia verificada, para começar a operação real.';

    public function handle(CleanBase $base, Backups $backups): int
    {
        if (! $this->input->isInteractive()) {
            return $this->stop('Execute num terminal interativo.');
        }
        $this->line('Este programa apaga os dados do ensaio e deixa o sistema pronto para começar a sério.');
        $this->line('Feche antes os caixas e os ecrãs. Só um administrador o pode fazer.');
        $admin = User::where('username', Str::lower(trim((string) $this->ask('Utilizador administrador'))))->first();
        $password = (string) $this->secret('Palavra-passe');
        if (! $admin?->active || ! $admin->hasPermission('operations.restore') || ! $admin->hasPermission('settings.manage') || $admin->must_change_password || ! Hash::check($password, $admin->password)) {
            return $this->stop('Acesso recusado. Nada foi apagado.');
        }
        if ($problem = $base->refusal($admin->establishment_id)) {
            return $this->stop($problem);
        }
        $this->newLine();
        $this->line('Vai ser apagado:');
        foreach ($base->preview($admin) ?: ['nada: a base já não tem dados' => null] as $name => $count) {
            $this->line('  - '.$name.($count === null ? '' : ': '.number_format($count, 0, ',', '.')));
        }
        $this->line('Fica: o restaurante (nome, morada e contacto), a sua conta de administrador e as cópias de segurança.');
        $this->newLine();
        if (trim((string) $this->ask('Para continuar, escreva '.self::WORD)) !== self::WORD) {
            return $this->stop('Cancelado. Nada foi apagado.');
        }
        $lock = Backups::lock('copias');
        if ($lock === null) {
            return $this->stop('Está outra cópia em curso. Tente daqui a pouco. Nada foi apagado.');
        }
        try {
            $this->line('A guardar uma cópia completa dos dados do ensaio...');
            $copy = $backups->full();
        } catch (Throwable $e) {
            return $this->stop("A cópia de segurança falhou, por isso nada foi apagado.\nPrepare as cópias com scripts\\preparar-copias.ps1 e volte a correr.\nDetalhe: ".Str::limit($e->getMessage(), 300));
        } finally {
            Backups::unlock($lock);
        }
        $this->info('Cópia verificada: '.$backups->path($copy->folder));
        try {
            $base->run($admin, $copy->folder);
        } catch (Throwable $e) {
            return $this->stop('A limpeza falhou e foi desfeita. Os dados continuam na base: '.$e->getMessage());
        }
        $this->newLine();
        $this->info('Base limpa. O modo ensaio acabou: a partir de agora os dados são reais.');
        foreach (['Entre com a sua conta.', 'Em Admin, confirme as Configurações e preencha a Faturação (NUIT, IVA e autorização da AT).',
            'Crie os dispositivos, as impressoras, as mesas, a equipa e os produtos.'] as $step => $text) {
            $this->line('  '.($step + 1).'. '.$text);
        }

        return self::SUCCESS;
    }

    private function stop(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
