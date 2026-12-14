<?php

namespace App\Console\Commands;

use App\Actions\Identity\CreateFirstAdministrator;
use App\Models\User;
use Illuminate\Console\Command;

class CreateAdministrator extends Command
{
    protected $signature = 'restaurant:admin {--establishment=LOCAL : Código do estabelecimento}';

    protected $description = 'Cria o primeiro administrador com palavra-passe introduzida em segredo.';

    public function handle(CreateFirstAdministrator $create): int
    {
        if (User::exists()) {
            $this->error('Já existem utilizadores. Utilize a gestão de contas.');

            return self::FAILURE;
        }
        if (! $this->input->isInteractive()) {
            $this->error('Execute num terminal interativo.');

            return self::FAILURE;
        }
        $restaurant = $this->ask('Nome do restaurante');
        $name = $this->ask('Nome do administrador');
        $username = $this->ask('Nome de utilizador (letras, números, ponto, hífen ou sublinhado)');
        $password = $this->secret('Palavra-passe (mínimo 12 caracteres)');
        $confirmation = $this->secret('Repita a palavra-passe');
        if ($password !== $confirmation) {
            $this->error('As palavras-passe não coincidem.');

            return self::FAILURE;
        }
        $create->execute((string) $username, (string) $name, (string) $password, (string) $this->option('establishment'), (string) $restaurant);
        $this->info('Administrador criado. Pode entrar na aplicação.');

        return self::SUCCESS;
    }
}
