# Desenvolvimento local

## Pré-requisitos

- Git com suporte a submódulos.
- Docker Engine e Docker Compose v2 (ou Docker Desktop com integração WSL habilitada).
- VS Code com a extensão Dev Containers, caso prefira abrir o ambiente integrado.
- Acesso ao GitHub para clonar o repositório e o submódulo Android.

O ambiente Docker de desenvolvimento contém PHP 8.4, Composer 2, Node.js 22 e PostgreSQL 17. Não é necessário instalar essas dependências diretamente no host quando o fluxo Docker é utilizado.

## Clonar o repositório

O Android fica em um submódulo Git. Para clonar o projeto já inicializando o submódulo:

~~~bash
git clone --recurse-submodules https://github.com/4gu14r/madruga-distro.git
cd madruga-distro
~~~

Caso o repositório já tenha sido clonado sem submódulos:

~~~bash
git submodule update --init --recursive
~~~

O submódulo é fixado em um commit pelo repositório principal. A atualização do projeto Android deve ser feita no repositório do submódulo e depois refletida como uma alteração de ponteiro no repositório principal.

## Subir o ambiente Docker

Crie o arquivo de ambiente local:

~~~bash
cp .env.example .env
~~~

Suba os serviços:

~~~bash
docker compose up --build -d
docker compose ps
~~~

O Compose inicia o PostgreSQL e o container de desenvolvimento Laravel. O comando padrão do container executa **composer run dev**, que inicia o servidor Laravel, o worker de fila local, o Pail e o Vite.

Acesse:

| Serviço | Endereço |
| --- | --- |
| Aplicação Laravel | http://localhost:8000 |
| Vite | http://localhost:5173 |
| PostgreSQL | localhost:5432 (publicado somente em loopback) |

O schema PostgreSQL local **app** é criado pelo script em **docker/postgres/init/** durante a inicialização de um volume novo.

### Alternativa: VS Code Dev Container

1. Copie **.env.example** para **.env** na raiz.
2. Abra a pasta do repositório no VS Code.
3. Selecione **Dev Containers: Reopen in Container**.
4. Aguarde a inicialização dos serviços Docker.
5. Execute as migrations e seeders conforme a próxima seção.

O Dev Container utiliza o mesmo **docker-compose.yaml** e o usuário interno **laravel**. Dependências Composer e npm ficam em volumes nomeados para não misturá-las com diretórios do host.

## Inicializar o banco local

Depois que o PostgreSQL estiver saudável, execute:

~~~bash
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
~~~

O seeder inicializa os papéis e permissões e chama os seeders de categoria, fornecedor, produto, estoque e movimentação. Os factories desses cadastros são chamados com quantidade zero; portanto, não são criados dados fictícios de negócio. Nenhum usuário padrão é criado. O primeiro cadastro de negócio recebe o papel **admin**.

O entrypoint de desenvolvimento cria **.env** se estiver ausente e gera **APP_KEY** somente quando ela está vazia. Isso não executa migrations nem apaga o banco.

## Comandos frequentes

Execute os comandos Artisan dentro do container:

~~~bash
# Estado e aplicação de migrations
docker compose exec app php artisan migrate:status
docker compose exec app php artisan migrate

# Inicializar/atualizar papéis e permissões
docker compose exec app php artisan db:seed

# Testes backend
docker compose exec app composer run test

# Testes unitários do frontend (Node 22)
docker compose exec app npm run test:unit

# Build de produção do frontend
docker compose exec app npm run build

# Instalar novamente dependências travadas nos lockfiles
docker compose exec app composer install
docker compose exec app npm ci

# Diagnóstico de conversões de pack
docker compose exec app php artisan packs:check

# Diagnóstico de e-mail
docker compose exec app php artisan mail:test destino@exemplo.com

# Acompanhar serviços e logs
docker compose ps
docker compose logs -f app
docker compose logs -f db
~~~

**composer run setup** instala dependências Composer/npm, garante APP_KEY e compila os assets. Não executa migrations, não cria usuário e não limpa o banco.

**composer run dev** mantém quatro processos de desenvolvimento: servidor Laravel, worker de fila, Pail e Vite. No Compose atual esse comando já é o CMD do container app.

## Banco de dados e dados locais

- O banco de desenvolvimento é PostgreSQL 17 no serviço Docker **db**.
- A persistência local fica no volume nomeado **postgres_data**.
- O usuário e a senha do Compose são credenciais locais de exemplo. Nunca as reutilize em produção.
- A suíte PHP completa é executada no CI tanto em SQLite quanto em PostgreSQL 17. Os jobs separados de compatibilidade continuam verificando diferenças específicas entre os drivers.
- O diretório antigo/volume MySQL não é migrado automaticamente para PostgreSQL. Se a instalação anterior tiver dados importantes, faça backup e planeje uma migração de dados separada.
- **docker compose down** para os containers e preserva os volumes.
- **docker compose down -v** remove os volumes nomeados e pode apagar o banco local. Não use como comando de parada normal.

## Testes e validação

~~~bash
# Suíte PHPUnit
docker compose exec app composer run test

# Build TypeScript, Vite e SSR
docker compose exec app npm run build

# Lint (o script aplica correções com --fix)
docker compose exec app npm run lint
~~~

O CI executa a suíte PHPUnit completa em SQLite e PostgreSQL 17, testes unitários focados no parser de dinheiro e comportamento de foco por teclado/mouse, build do frontend e builds/smoke test das imagens Docker de produção e desenvolvimento. ESLint não é um check obrigatório. Consulte **.github/workflows/ci.yml** para a definição exata.

Testes de API do SmartPOS:

- **tests/Feature/SmartAppCatalogApiTest.php**
- **tests/Feature/SmartAppSalesApiTest.php**

Testes de movimentação, estoque, packs, dashboard e auditoria ficam em **tests/Feature/**.

## Alterar a API SmartPOS

Quando mudar endpoint, validação, autenticação, campo, status ou resposta:

1. Atualize o controller/serviço e os testes.
2. Atualize **docs/api/openapi.yaml**.
3. Atualize **docs/SMARTAPP_PDV_API.md**.
4. Atualize a collection Postman quando o contrato mudar.
5. Valide a especificação:

~~~bash
npx @redocly/cli lint docs/api/openapi.yaml
~~~

Para visualizar a documentação OpenAPI localmente:

~~~bash
npx @redocly/cli preview-docs docs/api/openapi.yaml
~~~

## Proteção das branches

Consulte **docs/GITHUB_BRANCH_PROTECTION.md** para configurar as regras obrigatórias de Pull Request, CI e limpeza de branches no GitHub.

## Fluxo Git do projeto

- **dev** é a branch de integração e desenvolvimento.
- **main** é a branch que o blueprint Render acompanha para produção.
- Crie branches de funcionalidade, correção ou documentação a partir de **dev**.
- Abra PRs dessas branches para **dev**.
- Aguarde os checks obrigatórios do CI, resolva falhas e só então faça o merge.
- Após o merge, remova a branch de trabalho.
- A promoção de **dev** para **main** é uma etapa explícita de publicação. Não direcione uma feature diretamente para main.

O workflow **.github/workflows/ci.yml** executa validações em push e pull request para main e dev. O workflow de CI valida o código; ele não contém etapas de auto-merge ou exclusão automática de branches. O merge e a limpeza da branch são operações do fluxo de manutenção do repositório, salvo configuração equivalente nas regras do GitHub.

Mantenha documentação e testes na mesma PR da alteração funcional sempre que possível.