# Arquitetura do sistema

## Visão geral

Madruga Distro é uma aplicação web Laravel com interface Vue/Inertia para gestão de uma distribuidora. O backend concentra a validação e as regras de negócio; a interface web e o terminal SmartPOS consomem essas regras por caminhos diferentes.

A aplicação atual é um monólito Laravel: uma implantação executa uma instância da aplicação conectada a uma configuração de banco de dados. O projeto também contém o submódulo Android **madruga-smartpos**, que é versionado em um repositório próprio.

~~~text
Navegador web
    |
    | rotas web + Inertia
    v
Laravel 13 ------------------------------------+
    |                                          |
    | Eloquent / Services / Policies           | API REST / Sanctum
    |                                          |
    v                                          v
PostgreSQL                                Madruga SmartPOS
    |                                          |
    +-- produtos, estoque, movimentações       +-- catálogo
    +-- usuários e permissões                  +-- pedidos pendentes
    +-- auditoria                              +-- reservas de estoque

Laravel -- SMTP/Brevo
Laravel -- Telegram Bot API (webhook + alertas)
~~~

O diagrama representa os limites de integração, não uma arquitetura de microsserviços. O backend, os módulos web e os endpoints REST são parte do mesmo aplicativo Laravel.

## Stack

| Área | Tecnologia usada no repositório |
| --- | --- |
| Runtime PHP | PHP 8.4 na imagem Docker; Composer declara compatibilidade com PHP ^8.3 |
| Backend | Laravel 13 |
| Autenticação de API | Laravel Sanctum |
| Autorização | Policies/Gates e Spatie Laravel Permission |
| Auditoria | Spatie Laravel Activitylog e serviços específicos |
| Interface | Vue 3, TypeScript e Inertia.js 2 |
| Build frontend | Vite 8, Node.js 22 e npm |
| Banco principal | PostgreSQL 17 no Dev Container e PostgreSQL no Supabase em produção |
| Testes | PHPUnit 12; SQLite e PostgreSQL |
| Container | Docker multi-stage, Nginx, PHP-FPM e Supervisor |
| Hospedagem atual | Render Web Service + Supabase PostgreSQL |

## Organização do código

### Backend

| Caminho | Responsabilidade |
| --- | --- |
| app/Models | Entidades Eloquent e relacionamentos. |
| app/Http/Controllers | Entrada HTTP e coordenação de casos de uso. |
| app/Http/Requests | Validação das entradas recebidas. |
| app/Policies | Autorização das operações sobre recursos. |
| app/Services | Regras de negócio reutilizáveis e operações que envolvem mais de uma entidade. |
| app/Observers | Efeitos colaterais de alterações em modelos, principalmente movimentação de estoque. |
| app/Enums | Tipos de movimentação e direção de itens. |
| app/Schemas | Definições de campos usadas pelos módulos e filtros. |
| app/Console/Commands | Operações administrativas executadas via Artisan. |
| app/Listeners | Registro de eventos de autenticação. |
| app/Traits | Comportamentos compartilhados, como auditoria e filtros. |

### Rotas

- **routes/web.php** registra dashboard, perfil, área administrativa e inclui rotas de autenticação e lookups.
- **routes/modules/** divide as rotas CRUD de produtos, estoque, fornecedores e movimentações.
- **routes/lookups.php** oferece endpoints genéricos para campos auxiliares, atualmente com categoria registrada em **config/lookups.php**.
- **routes/api.php** registra a API v1 do SmartPOS e o webhook do Telegram.

As páginas Vue ficam em **resources/js/Pages/**. Componentes reutilizáveis, layouts e controles ficam em **resources/js/Components/** e **resources/js/Layouts/**.

## Módulos de negócio

### Dashboard

O DashboardService compõe KPIs e séries históricas a partir de movimentações e registros de estoque. A definição dos indicadores está descrita em [Regras de negócio](BUSINESS_RULES.md).

### Cadastros

- **Categorias** classificam produtos e também identificam combos quando o nome normalizado é Combo ou Combos.
- **Fornecedores** podem ser associados a movimentações de compra.
- **Produtos** têm nome, categoria e preço de venda. Produtos de combo possuem uma composição de produtos componentes.
- **Estoque** é armazenado em linhas relacionadas ao produto. Um produto pode possuir mais de uma linha de estoque.

### Movimentações

A entidade **Transition** representa o cabeçalho de uma movimentação. **TransitionItem** representa as linhas. O serviço **TransitionItemBuilder** transforma os dados do formulário em linhas persistidas; **TransitionItemObserver** é o responsável por aplicar ou estornar seus efeitos no estoque.

O modelo de movimentação e os itens usam exclusão lógica. Ao editar ou excluir uma movimentação, o sistema estorna os efeitos anteriores e aplica os efeitos da nova versão dentro da transação de banco de dados.

### SmartPOS

O terminal Android não é autoridade sobre preço ou quantidade disponível. A API Laravel consulta os preços e o estoque persistidos, cria pedidos pendentes e reserva o estoque. O contrato HTTP está em [SMARTAPP_PDV_API.md](SMARTAPP_PDV_API.md).

### Auditoria

A aplicação registra eventos de autenticação e atividades de modelos que usam o comportamento compartilhado de auditoria. Movimentações possuem um logger agregado próprio: a atividade guarda o cabeçalho e as linhas da movimentação em um snapshot, em vez de depender de eventos isolados dos itens.

### Telegram

Uma única conexão privada confirmada recebe alertas de estoque baixo. O endpoint do webhook recebe somente mensagens e usa o segredo configurado no servidor. O bot não disponibiliza consulta nem administração de estoque.

## Modelo de dados

As tabelas de negócio principais são:

| Tabela | Finalidade |
| --- | --- |
| users | Contas de acesso. |
| roles, permissions e tabelas pivô | Papéis e permissões do Spatie. |
| categories | Categorias de produto. |
| suppliers | Fornecedores. |
| products | Produtos e preço de venda. |
| product_components | Composição de produtos classificados como combo. |
| stocks | Linhas de estoque por produto. |
| transitions | Cabeçalhos de movimentações. |
| transition_items | Itens, quantidades, preços, direção e relacionamento entre combo e componentes. |
| activity_log | Eventos de auditoria. |
| personal_access_tokens | Tokens Sanctum usados por terminais. |
| smart_app_orders | Pedidos pendentes criados pelo PDV. |
| smart_app_stock_reservations | Quantidades reservadas por pedido e produto. |
| telegram_connections | Destino Telegram confirmado. |
| telegram_link_tokens | Tokens temporários de vinculação. |
| stock_low_stock_alert_states | Estado de alerta de cada linha de estoque. |

As migrations em **database/migrations/** são a fonte de verdade do esquema. As tabelas de negócio usam chaves estrangeiras; os modelos que suportam exclusão lógica preservam o registro com **deleted_at** em vez de apagar imediatamente a linha.

## Banco PostgreSQL e schema

A conexão PostgreSQL utiliza **DB_SCHEMA** como search path. O ambiente local cria o schema **app** no bootstrap do container PostgreSQL; em produção ele deve ser criado previamente no Supabase.

**DB_SCHEMA** seleciona um schema PostgreSQL, não um distribuidor ou tenant. A implementação atual não possui resolução dinâmica de cliente, troca de conexão por distribuidora ou isolamento multi-tenant automático. Cada implantação utiliza o banco/schema configurado para aquela instância.

## Submódulo Android

O arquivo **.gitmodules** declara o submódulo:

- Caminho: **madruga-smartpos/**
- Repositório: **4gu14r/madruga-smartapp-android**
- Branch de acompanhamento declarada: **dev**

O repositório principal armazena um gitlink para um commit específico do submódulo. Um clone completo deve inicializá-lo com **git submodule update --init --recursive**. Alterar o conteúdo do submódulo exige também atualizar e commitar o ponteiro no repositório principal.

## Limites arquiteturais atuais

Não trate os itens abaixo como funcionalidades disponíveis:

- Não existe roteamento de banco de dados por distribuidora nem isolamento multi-tenant implementado.
- A API SmartPOS ainda cria pedidos pendentes e reservas; não confirma pagamento nem gera a venda final automaticamente.
- A integração atual de estoque não modela depósitos ou locais de origem/destino. O tipo TRANSFER está definido, mas seu sinal de estoque é neutro.
- O serviço Render usa filesystem efêmero; uploads que precisem persistir exigem storage externo.
- A fila de produção está configurada como síncrona; não há worker dedicado configurado no blueprint atual.