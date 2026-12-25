<?php

namespace App\Console\Commands;

use App\Support\EmailBranding;
use Illuminate\Console\Command;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envia um e-mail de teste para conferir a configuração (Brevo ou outro provedor).
 * Nunca mostra a senha/chave do provedor.
 */
class MailTest extends Command
{
    protected $signature = 'mail:test {email : Endereço que receberá o e-mail de teste}';

    protected $description = 'Envia um e-mail de teste e mostra qual configuração de e-mail está em uso';

    public function handle(): int
    {
        $email = (string) $this->argument('email');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error("\"{$email}\" não é um e-mail válido.");

            return self::FAILURE;
        }

        $mailer = (string) config('mail.default');
        $config = (array) config("mail.mailers.{$mailer}", []);

        $this->table(['Configuração', 'Valor'], [
            ['Mailer (MAIL_MAILER)', $mailer],
            ['Servidor (MAIL_HOST)', $config['host'] ?? '-'],
            ['Porta (MAIL_PORT)', $config['port'] ?? '-'],
            ['Usuário (MAIL_USERNAME)', $this->mask($config['username'] ?? null)],
            ['Chave/senha (MAIL_PASSWORD)', ! empty($config['password']) ? 'definida' : 'NÃO definida'],
            ['Remetente (MAIL_FROM_ADDRESS)', config('mail.from.address')],
            ['Endereço do sistema (APP_URL)', config('app.url')],
        ]);

        try {
            $markdown = app(Markdown::class);

            Mail::send([
                'html' => fn (array $data) => $markdown->render('mail.test', $data),
                'text' => fn (array $data) => $markdown->renderText('mail.test', $data),
            ], [], function ($message) use ($email): void {
                $message->to($email)->subject('Teste de e-mail - '.config('mail.brand.name'));
                EmailBranding::attachInlineLogo($message->getSymfonyMessage());
            });
        } catch (Throwable $e) {
            $this->error('Falha ao enviar: '.$e->getMessage());
            $this->line('Confira usuário, chave SMTP, porta e se o remetente está validado no provedor.');

            return self::FAILURE;
        }

        if (in_array($mailer, ['log', 'array'], true)) {
            $this->warn("O mailer atual é \"{$mailer}\": NADA foi enviado de verdade. O e-mail foi apenas registrado (veja storage/logs/laravel.log).");
            $this->line('Para enviar de verdade, configure o MAIL_* no .env (veja docs/email-brevo.md).');

            return self::SUCCESS;
        }

        $this->info("E-mail de teste enviado para {$email}. Confira a caixa de entrada (e o spam).");

        return self::SUCCESS;
    }

    private function mask(?string $value): string
    {
        if (! $value) {
            return 'NÃO definido';
        }

        return substr($value, 0, 3).'***';
    }
}
