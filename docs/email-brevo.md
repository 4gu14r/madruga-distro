# E-mail do sistema (verificação de conta e recuperação de senha)

## Identidade visual dos e-mails

Os e-mails transacionais em Markdown usam o tema visual do Madruga Distro: logo no
cabeçalho, cartão claro, botão grafite e detalhes em azul. O tema é compartilhado
pelas notificações padrão do Laravel, incluindo verificação de conta e recuperação
de senha, e pelo comando `mail:test`.

A logo oficial (`public/imgs/madruga1.png`) é incorporada diretamente à mensagem como
imagem inline (CID). Gmail e Outlook não precisam buscar a imagem em `APP_URL`, então
ela também funciona durante testes com ngrok e quando o domínio da aplicação não está
acessível ao serviço de imagens do destinatário.

O nome da marca dos e-mails é configurado separadamente em `MAIL_BRAND_NAME`, com
valor padrão `Madruga Distro`. Ele não depende do `APP_NAME` definido no ambiente.

## O que o sistema faz

| Fluxo | O que acontece |
|---|---|
| **Cadastro** | A conta é criada, o usuário entra e cai na tela de verificação. Um e-mail com link é enviado. Sem clicar no link, ele **não acessa** dashboard, produtos, estoques, fornecedores, movimentações nem a área admin. |
| **Reenvio** | A tela de verificação tem o botão "Reenviar" (limite de 6 por minuto). |
| **Esqueci a senha** | O usuário informa o e-mail e recebe um link para criar uma nova senha. A resposta na tela é sempre a mesma, exista ou não conta com aquele e-mail (para ninguém descobrir quem é cadastrado). |
| **Redefinir a senha pelo link** | Também marca o e-mail como verificado (quem abriu o link provou que controla a caixa de entrada). |
| **Trocar o e-mail no perfil** | O e-mail novo precisa ser verificado: o link é enviado automaticamente. |

Contas que já existiam antes desta mudança são marcadas como verificadas pela migration
`mark_existing_users_as_verified`, para ninguém ficar sem acesso.

A API do SmartApp (PDV) usa tokens próprios e **não** é afetada pela verificação de e-mail.

## Enquanto o Brevo não estiver configurado

Com `MAIL_MAILER=log` (padrão) **nenhum e-mail é enviado**: o conteúdo de cada e-mail, incluindo o link, é
gravado em `storage/logs/laravel.log`. Dá para testar todo o fluxo em desenvolvimento copiando o link do log.

Para ver o último link (de verificação ou de redefinição de senha):

```bash
docker compose exec app grep -E "^[^<]*: http[^ ]*(verify-email|reset-password)[^ ]*$" storage/logs/laravel.log | tail -1
```

Copie a URL que aparece depois dos dois pontos e abra no navegador.

## Configurar o Brevo (SMTP)

Os passos abaixo são os do painel do Brevo na data desta documentação. Se algum nome de menu tiver mudado,
siga a documentação oficial do Brevo e use apenas os valores finais da etapa 4. Confira também o limite de
envios diários do seu plano.

1. **Crie a conta** em brevo.com.
2. **Cadastre e valide o remetente.** O endereço usado em `MAIL_FROM_ADDRESS` precisa estar validado
   no Brevo (menu de remetentes/domínios). Para boa entrega, autentique o domínio (registros SPF e DKIM
   no DNS). Sem isso os e-mails tendem a cair no spam ou ser recusados.
3. **Gere a chave SMTP** em *SMTP e API* → *SMTP*. O **login** SMTP e a **chave** SMTP não são a
   senha da sua conta.
4. **Preencha o `.env`** (no Docker de desenvolvimento, confira qual arquivo o container usa):

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_SCHEME=smtp
MAIL_USERNAME=login-smtp-do-brevo
MAIL_PASSWORD=chave-smtp-do-brevo
MAIL_FROM_ADDRESS="remetente-validado@seudominio.com.br"
MAIL_FROM_NAME="Madruga Distro"
MAIL_BRAND_NAME="Madruga Distro"
APP_URL=https://o-endereco-que-o-usuario-abre
```

5. **Reinicie** para aplicar: `docker compose restart app`
   (em produção, com cache de configuração, rode também `php artisan config:clear`).
6. **Teste**: `docker compose exec app php artisan mail:test seu@email.com`
   O comando mostra a configuração em uso (sem revelar a chave) e envia um e-mail de teste.

> **Nunca** coloque a chave SMTP no Git. O `.env` não deve ser versionado.

## Pontos de atenção

- **`APP_URL`**: os links dos e-mails são gerados com ele. Se estiver `http://localhost` e o usuário
  acessar por outro endereço (domínio, porta, ngrok), o link não vai funcionar.
- **Idioma**: os e-mails padrão do Laravel saem traduzidos conforme `APP_LOCALE` (use `pt_BR`).
- **Falha de envio**: se o Brevo estiver fora do ar ou mal configurado, o cadastro **não** quebra; o usuário
  vê um aviso e pode pedir o reenvio. O erro técnico fica em `storage/logs/laravel.log`.
- **Envio síncrono**: o e-mail é enviado durante a requisição (não há fila em execução no Docker atual).
  Se no futuro houver um worker de fila, o envio pode ser movido para a fila.
- **Limite de tentativas**: "esqueci a senha" e "redefinir senha" aceitam 6 requisições por minuto por IP.
