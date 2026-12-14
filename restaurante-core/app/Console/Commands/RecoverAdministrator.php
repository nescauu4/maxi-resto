<?php

namespace App\Console\Commands;

use App\Actions\Identity\RecoverAccount;
use App\Models\User;
use Illuminate\Console\Command;

class RecoverAdministrator extends Command
{
    protected $signature = 'restaurant:recover {username : Conta a recuperar}';

    protected $description = 'Recuperação de manutenção local; revoga sessões e emite segredo de uso único.';

    public function handle(RecoverAccount $recover): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Requer terminal interativo.');

            return self::FAILURE;
        }
        $user = User::where('username', strtolower(trim($this->argument('username'))))->firstOrFail();
        $reason = (string) $this->ask('Motivo da recuperação (mínimo 5 caracteres)');
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            $this->error('Motivo inválido.');

            return self::FAILURE;
        }
        if (! $this->confirm('Revogar as sessões e substituir o acesso desta conta?')) {
            return self::FAILURE;
        }
        $secret = $recover->execute(null, $user, $reason, true);
        $this->warn('Segredo apresentado apenas agora; válido durante 30 minutos:');
        $this->line($secret);
        $this->info('Entre com este segredo e defina uma nova palavra-passe.');

        return self::SUCCESS;
    }
}
