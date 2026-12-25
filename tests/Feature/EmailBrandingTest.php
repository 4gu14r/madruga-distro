<?php

namespace Tests\Feature;

use Illuminate\Mail\Markdown;
use Tests\TestCase;

class EmailBrandingTest extends TestCase
{
    public function test_markdown_emails_render_the_madruga_logo_and_brand_theme(): void
    {
        config([
            'app.name' => 'Madruga Distro',
            'app.url' => 'https://madruga.example',
        ]);

        $html = (string) app(Markdown::class)->render('mail.test');

        $this->assertStringContainsString(
            'src="https://madruga.example/imgs/madruga1.png"',
            $html
        );
        $this->assertStringContainsString('alt="Madruga Distro"', $html);
        $this->assertStringContainsString('border-bottom: 3px solid #2563eb', $html);
        $this->assertStringContainsString('background-color: #1f2937', $html);
        $this->assertStringContainsString('Acessar o Madruga Distro', $html);
    }

    public function test_markdown_emails_keep_their_plain_text_representation(): void
    {
        config(['app.name' => 'Madruga Distro']);

        $text = (string) app(Markdown::class)->renderText('mail.test');

        $this->assertStringContainsString('Madruga Distro', $text);
        $this->assertStringContainsString('Teste de e-mail', $text);
    }
}
