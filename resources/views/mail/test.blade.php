<x-mail::message>
# Olá!

Este é um e-mail de teste do **{{ config('mail.brand.name', 'Madruga Distro') }}**.

Se você recebeu esta mensagem, o envio de e-mails está funcionando corretamente.

<x-mail::button :url="rtrim(config('app.url'), '/')">
Acessar o Madruga Distro
</x-mail::button>

Esta mensagem confirma que o envio e a identidade visual dos e-mails estão configurados.

</x-mail::message>
