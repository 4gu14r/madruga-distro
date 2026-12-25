<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Markdown;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class EmailBrandingTest extends TestCase
{
    public function test_markdown_emails_render_the_madruga_logo_and_brand_theme_without_external_images(): void
    {
        config([
            'app.name' => 'Laravel',
            'app.url' => 'https://madruga.example',
            'mail.brand.name' => 'Madruga Distro',
            'mail.brand.logo_path' => 'imgs/madruga1.png',
        ]);

        $html = (string) app(Markdown::class)->render('mail.test');

        $this->assertStringContainsString(
            'src="cid:madruga-distro-logo@emails.madruga-distro"',
            $html
        );
        $this->assertStringContainsString('alt="Madruga - Distribuidora &amp; Tabacaria"', $html);
        $this->assertStringContainsString('MADRUGA', $html);
        $this->assertStringContainsString('DISTRIBUIDORA &amp; TABACARIA', $html);
        $this->assertStringContainsString('border-bottom: 4px solid #D9A900', $html);
        $this->assertStringContainsString('Acessar o Madruga Distro', $html);
        $this->assertStringNotContainsString('Laravel', $html);
        $this->assertStringNotContainsString('https://madruga.example/imgs/', $html);
    }

    public function test_markdown_emails_keep_their_branded_plain_text_representation(): void
    {
        config(['app.name' => 'Laravel', 'mail.brand.name' => 'Madruga Distro']);

        $text = (string) app(Markdown::class)->renderText('mail.test');

        $this->assertStringContainsString('Madruga Distro', $text);
        $this->assertStringContainsString('e-mail de teste', $text);
        $this->assertStringNotContainsString('Laravel', $text);
    }

    public function test_verification_notification_uses_the_madruga_brand_and_embeds_its_logo(): void
    {
        $user = new User(['name' => 'Usuário de teste', 'email' => 'teste@example.com']);
        $user->setAttribute($user->getKeyName(), 123);

        $mail = (new VerifyEmail())->toMail($user);

        $this->assertStringContainsString('Verifique', $mail->subject);
        $this->assertStringContainsString('verificar', mb_strtolower(implode(' ', $mail->introLines)));
        $this->assertSame('Atenciosamente, Madruga Distro', $mail->salutation);
        $this->assertCount(1, $mail->callbacks);

        $email = new Email();
        $mail->callbacks[0]($email);

        $this->assertCount(1, $email->getAttachments());
        $this->assertSame(
            'madruga-distro-logo@emails.madruga-distro',
            $email->getAttachments()[0]->getContentId()
        );
        $this->assertSame('inline', $email->getAttachments()[0]->getDisposition());
    }

    public function test_password_reset_notification_keeps_its_token_and_uses_the_madruga_brand(): void
    {
        $user = new User(['name' => 'Usuário de teste', 'email' => 'teste@example.com']);
        $user->setAttribute($user->getKeyName(), 123);
        $mail = (new ResetPassword('reset-token-for-test'))->toMail($user);

        $this->assertSame('Redefina sua senha', $mail->subject);
        $this->assertStringContainsString('/reset-password/reset-token-for-test', $mail->actionUrl);
        $this->assertSame('Atenciosamente, Madruga Distro', $mail->salutation);
        $this->assertCount(1, $mail->callbacks);

        $email = new Email();
        $mail->callbacks[0]($email);

        $this->assertCount(1, $email->getAttachments());
        $this->assertSame(
            'madruga-distro-logo@emails.madruga-distro',
            $email->getAttachments()[0]->getContentId()
        );
    }
}
