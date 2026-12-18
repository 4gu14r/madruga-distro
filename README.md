# Madruga Distro

Sistema web de gestão para distribuidoras, com controle de produtos, estoque, movimentações, combos, dashboard, permissões, auditoria e integração com o terminal Madruga SmartPOS.

O backend centraliza as regras de negócio. A interface web usa Vue/Inertia e o aplicativo Android consome uma API REST autenticada pelo Laravel Sanctum.

## Funcionalidades atuais

- Cadastro e gerenciamento de categorias, fornecedores e produtos.
- Estoque com múltiplos registros por produto e filtros.
- Movimentações de compra, venda, devolução, transferência registrada e ajuste.
- Combos com composição de produtos e baixa de estoque pelos componentes.
- Abertura automática configurável de packs durante vendas de unidades avulsas.
- Dashboard com indicadores de estoque, movimentações, vendas, compras e fornecedores.
- Cadastro com verificação de e-mail, recuperação de senha e controle de acesso.
- Papéis, permissões e auditoria de atividades e movimentações.
- API SmartPOS para consulta do catálogo, criação de pedidos pendentes e reserva de estoque.
- Alertas de estoque baixo por Telegram.
- Interface traduzida para português e inglês.

## Stack

| Camada | Tecnologia |
| --- | --- |
| Backend | Laravel 13, PHP 8.4 (Composer permite PHP ^8.3) |
| Frontend | Vue 3, TypeScript, Inertia.js 2 e Vite 8 |
| Banco | PostgreSQL 17 no desenvolvimento; PostgreSQL/Supabase na produção |
| Autenticação de API | Laravel Sanctum |
| Permissões | Spatie Laravel Permission |
| Auditoria | Spatie Laravel Activitylog + logger agregado de movimentações |
| Testes | PHPUnit, SQLite e PostgreSQL |
| Containers | Docker multi-stage, Docker Compose e VS Code Dev Containers |
| Produção | Render Web Service + Supabase PostgreSQL |

## Início rápido (Docker)

Clone o repositório incluindo o submódulo Android:

~~~bash
git clone --recurse-submodules https://github.com/4gu14r/madruga-distro.git
cd madruga-distro
cp .env.example .env
docker compose up --build -d
~~~

Aguarde o PostgreSQL ficar saudável e inicialize o banco:

~~~bash
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
~~~

Acesse **http://localhost:8000**. O Vite fica em **http://localhost:5173**.

O container de desenvolvimento inicia automaticamente o servidor Laravel, o worker de fila local, o Pail e o Vite. Também é possível abrir a pasta no VS Code e usar **Dev Containers: Reopen in Container**.

O seeder cria papéis/permissões e executa os seeders dos cadastros. Os factories de negócio usam quantidade zero; nenhum usuário ou dado fictício de produto, estoque ou fornecedor é criado. O primeiro usuário de negócio que se cadastrar recebe o papel **admin**; os usuários seguintes recebem **user**.

> Se já houver dados no ambiente MySQL antigo, faça backup e planeje a migração separadamente. O Compose atual usa o volume PostgreSQL **postgres_data** e não copia dados automaticamente. Evite **docker compose down -v**, pois ele remove os volumes nomeados.

## Documentação

A documentação técnica e operacional está organizada em [docs/README.md](docs/README.md).

Principais documentos:

- [Arquitetura do sistema](docs/ARCHITECTURE.md)
- [Regras de negócio](docs/BUSINESS_RULES.md)
- [Usuários e permissões](docs/ACCESS_CONTROL.md)
- [Desenvolvimento local e fluxo Git](docs/DEVELOPMENT.md)
- [Operação, Render e Supabase](docs/OPERATIONS.md)
- [Versões, changelog e publicação](docs/RELEASING.md)
- [Integrações](docs/INTEGRATIONS.md)
- [Contrato da API SmartPOS](docs/SMARTAPP_PDV_API.md)
- [Configuração Docker](DOCKER_SETUP.md)

## Comandos úteis

~~~bash
docker compose ps
docker compose logs -f app
docker compose logs -f db
docker compose exec app php artisan migrate:status
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
docker compose exec app composer run test
docker compose exec app npm run build
docker compose down
~~~

Use **docker compose down** para parar os serviços preservando dados. Não use **down -v** em uma parada comum.

## Testes e CI

A suíte automatizada usa PHPUnit. O GitHub Actions executa a suíte backend completa em SQLite, testes de compatibilidade SQLite/PostgreSQL, build de produção do frontend e builds/smoke test das imagens Docker.

~~~bash
docker compose exec app composer run test
docker compose exec app npm run build
~~~

## Branches e produção

- **dev** é a branch de integração. Features, correções e documentação devem entrar nela por pull request após aprovação do CI.
- **main** é a branch de publicação acompanhada pelo blueprint Render.
- A promoção de **dev** para **main** é uma etapa explícita. Não envie features diretamente para main.

O deploy e a criação de uma versão são etapas diferentes. O Render publica o código que chega à **main**; tags e GitHub Releases devem ser criadas apenas para marcos relevantes do produto. Consulte [o processo de publicação](docs/RELEASING.md).

O guia de deploy explica configuração do Supabase, variáveis Render, migrações controladas, filas, logs e armazenamento: [Operação e produção](docs/OPERATIONS.md).

## Limites conhecidos da implementação atual

- A aplicação ainda não possui roteamento de banco por distribuidora nem isolamento multi-tenant automático.
- A API SmartPOS cria pedidos pendentes e reservas; confirmação de pagamento e geração automática da venda final ainda não fazem parte do fluxo.
- O tipo **TRANSFER** está disponível, mas não altera o estoque porque ainda não há depósitos/locais de origem e destino modelados.
- O filesystem do container Render é efêmero; arquivos que precisem persistir exigem storage externo.
- A fila de produção está configurada como síncrona e não há worker dedicado no blueprint atual.
