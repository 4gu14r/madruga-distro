# 📦 Sistema de Gestão de Estoque

Sistema web para controle de **estoque** com **dashboard gerencial**, **controle de acesso por papéis** e **trilha de auditoria** completa.

> Desenvolvido com Laravel + Inertia.js + Vue 3.

---

## Índice

- [Sobre o projeto](#sobre-o-projeto)
- [Funcionalidades](#funcionalidades)
- [Observação técnica importante](#observação-técnica-importante)
- [Stack tecnológica](#stack-tecnológica)
- [Pré-requisitos](#pré-requisitos)
- [Instalação](#instalação)
  - [Opção A — Ambiente local](#opção-a--ambiente-local-php--node-instalados-na-máquina)
  - [Opção B — Docker](#opção-b--docker)
- [Acesso padrão (usuário de teste)](#acesso-padrão-usuário-de-teste)
- [Módulos do sistema](#módulos-do-sistema)
- [Estrutura de pastas](#estrutura-de-pastas-resumida)
- [Scripts disponíveis](#scripts-disponíveis)
- [Testes](#testes)
- [Licença](#licença)

---

## Sobre o projeto

Este sistema foi criado para dar a uma empresa **visibilidade e controle sobre o próprio estoque**: quantos produtos existem, quanto entrou e saiu, quem são os fornecedores e como o negócio está indo (via dashboard), tudo em uma única aplicação web, com login e permissões por usuário.

Toda movimentação de estoque (compra, venda, devolução, transferência ou ajuste) é registrada de forma auditável, e o **saldo de cada produto é recalculado automaticamente** a partir dessas movimentações — ninguém precisa editar a quantidade em estoque manualmente.

## Funcionalidades

**Autenticação e acesso**
- Login, registro, recuperação e confirmação de senha, verificação de e-mail
- Controle de acesso por papéis e permissões (`admin`, `user`)
- Tela de administração de usuários e de permissões

**Auditoria**
- Log de alterações relevantes no sistema (quem fez o quê e quando)
- Registro de tentativas de login
- Tela dedicada para consulta dos logs de auditoria

**Dashboard gerencial**
- Indicadores (KPIs) de estoque e movimentação
- Gráficos de faturamento x gasto com reposição
- Tendência de movimentação nos últimos dias
- Ranking de fornecedores mais ativos
- Produtos mais e menos vendidos

**Fornecedores**
- Cadastro simples de fornecedores, usados nas movimentações de compra

**Produtos**
- Nome, preço de venda e categoria
- Categoria pode ser criada direto na tela de cadastro do produto, sem precisar sair da tela

**Estoque**
- Saldo atual por produto
- Atualizado automaticamente sempre que uma movimentação é lançada (nunca editado manualmente)

**Movimentações**
- Tipos suportados: **Compra**, **Venda**, **Devolução**, **Transferência** e **Ajuste**
- Cada movimentação pode conter vários itens (produto + quantidade + preço unitário)
- O estoque de cada produto é recalculado automaticamente a cada item lançado

**Internacionalização**
- Interface disponível em português (pt_BR) e inglês

## Observação técnica importante

O tipo de movimentação **Transferência, Devolução e Ajuste ** já existe no sistema (aparece como opção ao lançar uma movimentação), mas **ainda não estão programados para serem usados** — hoje só os tipos `Compra` e `Venda` têm o efeito de altera o saldo de estoque automaticamente.

## Stack tecnológica

| Camada | Tecnologias |
|---|---|
| Backend | PHP 8.3+, Laravel 13, Inertia.js (adapter Laravel), Laravel Breeze, Laravel Sanctum |
| Autorização e auditoria | `spatie/laravel-permission`, `spatie/laravel-activitylog` |
| Frontend | Vue 3 + TypeScript, Inertia.js (adapter Vue), Vite, Tailwind CSS |
| Gráficos | ApexCharts / Chart.js |
| Outros (frontend) | `laravel-vue-i18n` (traduções), Maska (máscaras de input), v-calendar |
| Banco de dados | SQLite (padrão em ambiente local) ou MySQL 9 (via Docker) |
| Infraestrutura | Docker (build multi-stage dev/produção), Docker Compose, Nginx (produção), Dev Containers (VS Code) |

## Pré-requisitos

- PHP 8.3 ou superior, com as extensões padrão exigidas pelo Laravel (`mbstring`, `pdo`, `xml`, `curl`, `zip`, `gd`, `intl`)
- Composer 2.x
- Node.js 20+ e NPM
- SQLite (padrão) **ou** MySQL 8/9, caso não use SQLite
- Docker e Docker Compose — apenas se for usar a opção com containers

## Instalação

### Opção A — Ambiente local (PHP + Node instalados na máquina)

```bash
git clone <url-do-repositorio>
cd <pasta-do-projeto>

composer install
npm install

cp .env.example .env
php artisan key:generate

# .env.example usa SQLite por padrão — crie o arquivo do banco:
touch database/database.sqlite

php artisan migrate --seed
```

Suba a aplicação com um único comando (recomendado):

```bash
composer run dev
```

Esse comando roda `migrate:fresh --seed` e sobe, em paralelo e no mesmo terminal: o servidor Laravel (`serve`), o worker de filas (`queue:listen`), os logs (`pail`) e o Vite (`npm run dev`).

Se preferir controlar cada processo manualmente, em dois terminais separados:

```bash
php artisan serve   # terminal 1 — http://localhost:8000
npm run dev          # terminal 2 — Vite (hot reload)
```

### Opção B — Docker

```bash
git clone <url-do-repositorio>
cd <pasta-do-projeto>
cp .env.local .env

docker-compose up --build
```

Isso sobe dois containers: `app` (Laravel + Vite, com hot-reload) e `db` (MySQL 9). A aplicação fica em `http://localhost:8000` e o Vite (HMR) em `http://localhost:5173`.

> **Atenção:** o `docker-compose.yaml` já usa por padrão o estágio de **desenvolvimento** da imagem (hot-reload ligado). Para simular o ambiente de **produção** (imagem otimizada + Nginx na frente), use o arquivo dedicado:
> ```bash
> docker-compose -f docker-compose.prod.yaml up --build
> ```

## Módulos do sistema

| Módulo | O que faz |
|---|---|
| **Dashboard** | Visão geral: KPIs, gráficos de faturamento x gasto, tendências e rankings |
| **Fornecedores** | Cadastro dos fornecedores usados nas movimentações de compra |
| **Produtos** | Cadastro de produtos, com preço de venda e categoria |
| **Estoque** | Consulta do saldo atual de cada produto (somente leitura — atualizado pelas movimentações) |
| **Movimentações** | Lançamento de compras, vendas, devoluções, transferências e ajustes, com múltiplos itens por lançamento |
| **Usuários** *(admin)* | Gestão de usuários do sistema e seus papéis |
| **Permissões** *(admin)* | Gestão de permissões associadas a cada papel |
| **Logs de auditoria** *(admin)* | Histórico de alterações e tentativas de login no sistema |

## Estrutura de pastas (resumida)

```
├── app/
│   ├── Http/Controllers/         # Controllers de domínio (Product, Stock, Supplier, Transition...)
│   │   └── Admin/                # Usuários, Permissões, Logs de auditoria
│   ├── Models/                   # Product, Stock, Supplier, Transition, TransitionItem, Category, User
│   ├── Observers/                # Regra de atualização automática de estoque (TransitionItemObserver)
│   ├── Policies/                 # Regras de autorização por módulo
│   ├── Schemas/                  # Definições usadas para montar tabelas/formulários no frontend
│   └── Services/Dashboard/       # Cálculo dos KPIs e gráficos do dashboard
├── resources/js/
│   ├── Pages/                    # Telas Inertia (Dashboard, Produtos, Fornecedores, Estoque, Movimentações, Admin, Auth)
│   ├── Components/               # Componentes Vue reutilizáveis (tabela, formulário, filtros...)
│   └── Layouts/
├── routes/
│   ├── web.php, auth.php
│   └── modules/                  # Rotas separadas por módulo
├── database/
│   ├── migrations/ factories/ seeders/
├── docker/, Dockerfile, docker-compose*.yaml
└── lang/{en,pt_BR}/              # Traduções da interface
```

## Scripts disponíveis

**Backend (Composer)**
```bash
composer run setup   # instalação completa (composer, .env, key, migrate, npm, build)
composer run dev      # servidor + fila + logs + vite, tudo junto
composer run test     # limpa config e roda a suíte de testes
```

**Frontend (NPM)**
```bash
npm run dev     # Vite em modo desenvolvimento (hot reload)
npm run build   # build de produção (client + SSR)
npm run lint    # ESLint com correção automática
```

## Testes

```bash
php artisan test
# ou
composer run test
```

A suíte cobre autenticação (login, registro, verificação de e-mail, reset de senha) e os módulos de Produtos, Estoque, Fornecedores, Movimentações e Perfil.

## Licença

Este é um projeto desenvolvido sob demanda para um cliente. Defina com o cliente os termos de propriedade/uso do código antes de tornar o repositório público ou reutilizá-lo em outros projetos — atualmente não há um arquivo `LICENSE` no repositório.