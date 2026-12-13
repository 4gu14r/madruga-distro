<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class IssuePdvToken extends Command
{
    protected $signature = 'pdv:issue-token
                            {email : E-mail da conta que será vinculada ao terminal}
                            {--name=Point-Smart-2 : Nome identificador do token}
                            {--days=90 : Validade do token em dias (1 a 365)}';

    protected $description = 'Emite um token Sanctum para consulta do catálogo e criação de pedidos pelo PDV.';

    public function handle(): int
    {
        $user = User::query()
            ->where('email', $this->argument('email'))
            ->first();

        if (! $user) {
            $this->error('Nenhum usuário foi encontrado com esse e-mail.');

            return self::FAILURE;
        }

        $days = (int) $this->option('days');

        if ($days < 1 || $days > 365) {
            $this->error('A validade deve ficar entre 1 e 365 dias.');

            return self::FAILURE;
        }

        $name = trim((string) $this->option('name'));

        if ($name === '') {
            $this->error('Informe um nome para identificar o token.');

            return self::FAILURE;
        }

        $issuedToken = $user->createToken(
            $name,
            ['catalog:read', 'sales:write'],
            now()->addDays($days),
        );

        $this->newLine();
        $this->info('Token criado. Copie-o agora; ele não será exibido novamente:');
        $this->line($issuedToken->plainTextToken);
        $this->newLine();
        $this->comment("Usuário: {$user->email}");
        $this->comment('Expira em: '.$issuedToken->accessToken->expires_at?->toDateTimeString());
        $this->comment('Permissões: catalog:read e sales:write');

        return self::SUCCESS;
    }
}
