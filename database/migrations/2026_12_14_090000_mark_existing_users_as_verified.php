<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * A verificação de e-mail passa a ser obrigatória. Quem já tinha acesso antes dessa mudança
     * continua com acesso: contas existentes sem verificação são marcadas como verificadas, senão
     * todos ficariam bloqueados na tela de verificação. Só contas criadas a partir de agora precisam
     * confirmar o e-mail.
     */
    public function up(): void
    {
        DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        // Irreversível de propósito: não há como saber quais contas estavam sem verificação.
    }
};
