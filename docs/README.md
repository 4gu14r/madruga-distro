# Documentação do Madruga Distro

Esta pasta reúne a documentação funcional, técnica e operacional do projeto. O conteúdo descreve o comportamento encontrado no código da branch **dev**; recursos planejados ou ainda não concluídos são identificados como limitações, não como funcionalidades disponíveis.

## Comece por aqui

| Documento | Conteúdo |
| --- | --- |
| [Visão geral e arquitetura](ARCHITECTURE.md) | Componentes, camadas, módulos, entidades, banco de dados e limites arquiteturais atuais. |
| [Regras de negócio](BUSINESS_RULES.md) | Estoque, movimentações, combos, abertura de packs, dashboard e reservas do PDV. |
| [Usuários, papéis e permissões](ACCESS_CONTROL.md) | Cadastro, primeiro administrador, papéis, autorização e auditoria. |
| [Desenvolvimento local](DEVELOPMENT.md) | Pré-requisitos, Docker/Dev Container, comandos, testes e fluxo Git. |
| [Operação e produção](OPERATIONS.md) | Render, Supabase, variáveis de ambiente, deploy, migrações, filas e armazenamento. |
| [Versões e publicação](RELEASING.md) | Versionamento, changelog, GitHub Releases, Dependabot e checklist de publicação. |
| [Integrações](INTEGRATIONS.md) | SmartPOS, e-mail/Brevo e alertas Telegram. |

## Guias especializados

- [Configuração Docker e deploy](../DOCKER_SETUP.md)
- [Changelog do projeto](../CHANGELOG.md)
- [Contrato da API SmartPOS](SMARTAPP_PDV_API.md)
- [OpenAPI 3.1](api/openapi.yaml)
- [Collection Postman](api/postman/SmartApp-PDV.postman_collection.json)
- [Environment Postman local](api/postman/SmartApp-PDV.local.postman_environment.json)
- [E-mail transacional com Brevo](email-brevo.md)
- [Alertas de estoque baixo no Telegram](telegram-low-stock-alerts.md)

## Fonte de verdade

A implementação é a fonte de verdade para regras executáveis. Quando houver divergência, confira os arquivos indicados nos documentos e atualize código, testes e documentação na mesma alteração.

- Configuração de ambiente: **.env.example**, **config/**, **render.yaml** e **docker-compose.yaml**.
- Rotas web e API: **routes/**.
- Estrutura de dados: **database/migrations/**.
- Regras de estoque e movimentações: **app/Services/Stock/**, **app/Services/Transition/** e **app/Observers/**.
- Integração do terminal: **app/Services/SmartApp/**, **app/Http/Controllers/Api/** e **docs/api/openapi.yaml**.
- Regras de autorização: **app/Policies/**, **database/seeders/** e **app/Providers/AppServiceProvider.php**.
- Testes: **tests/Feature/** e **tests/Unit/**.

## Manutenção

Ao alterar uma funcionalidade, atualize o documento correspondente e os links deste índice. Alterações no contrato HTTP do SmartPOS também exigem atualizar a especificação OpenAPI, a collection Postman e os testes da API.
