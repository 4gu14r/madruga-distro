<x-mail::message>
# Teste de e-mail

Este é um e-mail de teste do **{{ config('app.name') }}**.

Se você recebeu esta mensagem, o envio de e-mails está funcionando corretamente.

<x-mail::button :url="rtrim(config('app.url'), '/')">
Acessar o Madruga Distro
</x-mail::button>

Esta mensagem confirma apenas a configuração de envio de e-mails.
</x-mail::message>
