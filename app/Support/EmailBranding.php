<?php

namespace App\Support;

use Illuminate\Notifications\Messages\MailMessage;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\File;

class EmailBranding
{
    public static function withInlineLogo(MailMessage $message): MailMessage
    {
        return $message->withSymfonyMessage(static function (Email $email): void {
            self::attachInlineLogo($email);
        });
    }

    public static function attachInlineLogo(Email $email): void
    {
        $path = public_path((string) config('mail.brand.logo_path', 'imgs/madruga1.png'));

        if (! is_file($path)) {
            throw new RuntimeException('The Madruga Distro email logo was not found: '.$path);
        }

        $logo = new DataPart(
            new File($path),
            'madruga-distro-logo.png',
            'image/png'
        );

        $logo->setContentId((string) config('mail.brand.logo_cid'))
            ->asInline();

        $email->addPart($logo);
    }
}
