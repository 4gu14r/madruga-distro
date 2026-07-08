# LIV Template

Template Laravel + Inertia/Vue com um gerador de módulos CRUD completo via `php artisan make:module`.

Este README é um **guia de sobrevivência** para criar módulos sem quebrar migrations, factories, relacionamentos, enums ou a renderização automática no Vue.

## Visão geral do gerador

O comando principal é:

```bash
php artisan make:module NomeDoModulo --fields='[...]'
```

Ao executar o comando, o projeto gera automaticamente:

- **Model**, **migration**, **factory** e **seeder**.
- **Controller**, **requests**, **policy** e **testes**.
- **Schema PHP** usado pelo frontend para montar listagem, filtros, busca e formulário.
- **Views Vue/Inertia** de index e formulário.
- **Rotas**, **navegação**, **traduções** e **widget de dashboard**.
- **Enums PHP** quando o campo for do tipo `enum`.

## Antes de começar

Instale as dependências e prepare o projeto conforme o fluxo padrão Laravel/Vite:

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Configure o banco no `.env` e rode as migrations iniciais:

```bash
php artisan migrate
```

Para desenvolver a aplicação, normalmente você usará dois terminais:

```bash
php artisan serve
```

```bash
npm run dev
```

## As 3 regras de ouro do `make:module`

### 1. Regra do nome nas relações: `"relation": "name"`

Sempre que um campo terminar com `_id`, ele será tratado como chave estrangeira.

Para o painel Vue mostrar um texto amigável em vez do ID numérico, informe qual coluna do registro relacionado deve aparecer:

```json
{"name":"user_id","type":"integer","relation":"name"}
```

Neste exemplo:

- O banco cria uma foreign key para a tabela `users`.
- O model recebe uma relação `user()`.
- A listagem pode exibir `user.name`.
- A busca também consegue apontar para o atributo textual relacionado.

> Dica: use valores como `name`, `title`, `code`, `label` ou qualquer coluna real existente no model relacionado.

### 2. Regra de ocultação: `"format": "hide"`

Por padrão, campos aparecem na listagem e no formulário, exceto campos internos adicionados pelo schema como `id`.

Para ocultar um campo gerado da listagem e do formulário, use:

```json
{"name":"project_id","type":"integer","relation":"name","format":"hide"}
```

Esse formato marca o campo como não exibível no schema automático. Use com cuidado: se você precisa escolher esse campo no cadastro/edição, não use `hide`.

### 3. Use JSON para enums

Enums funcionam melhor usando JSON na flag `--fields`, porque arrays são preservados corretamente:

```json
{"name":"status","type":"enum","options":["planned","in_progress","completed"]}
```

Isso permite que o gerador crie:

- Coluna `enum` na migration.
- Enum PHP em `app/Enums`.
- Opções para formulário e filtros.
- Traduções para as opções.
- Factory escolhendo uma opção válida.

### 4. Tabelas de apoio (lookup): `--lookup`

Nem toda tabela precisa de tela própria. Para uma tabela que só existe para alimentar uma chave estrangeira em outro módulo (ex.: `Category`, `Brand`, `Status`), gere ela com a flag `--lookup`:

```bash
php artisan make:module Category --fields="name:string" --lookup
```

Isso gera **apenas** Model, migration, factory e seeder. Não são criadas Controller, Policy, Requests, Testes, Schema, telas Vue (`Index.vue`/`Form.vue`), rota web nem item de menu.

Na primeira vez que você usar `--lookup`, o gerador também cria (uma única vez, reaproveitado por todas as próximas tabelas lookup):

- `app/Http/Controllers/Api/LookupController.php` — controller genérico que atende qualquer tabela lookup.
- `routes/lookups.php` — rotas `GET/POST/DELETE /lookups/{key}`, incluídas em `routes/web.php`.
- `config/lookups.php` — registro de quais models são lookup, sua tabela e qual coluna é exibida (a primeira entre `name`, `title`, `label`, `description`, ou o primeiro campo informado).

Depois de criar a tabela lookup, use-a normalmente como chave estrangeira em um módulo completo:

```bash
php artisan make:module Product --fields='[
  {"name":"name","type":"string"},
  {"name":"category_id","type":"integer","relation":"name"}
]'
```

Como `category` está registrada em `config/lookups.php`, o gerador detecta isso automaticamente e troca o `<SelectInput>` estático por um `<SelectCreatable>`: um combobox com busca (server-side, com limite de itens carregados por vez), criação de novo item sem sair da página e exclusão inline — tudo via `/lookups/category`. Você não precisa fazer nada além de gerar as duas tabelas nessa ordem (lookup primeiro, módulo completo depois).

> Se quiser tratar `category` como lookup **e** também dar a ela seu próprio CRUD completo mais tarde, é só rodar `make:module Category --fields="..."` de novo sem `--lookup` — o gerador vai criar a Controller/Views normalmente por cima do que já existe.

## Sintaxe recomendada: JSON

A forma mais segura e completa é passar `--fields` como um array JSON:

```bash
php artisan make:module Project --fields='[{"name":"name","type":"string"},{"name":"status","type":"enum","options":["planned","in_progress","completed"]}]'
```

Cada objeto representa uma coluna/campo do módulo.

### Propriedades aceitas no JSON

| Propriedade | Tipo | Exemplo | Obrigatório? | Descrição |
| --- | --- | --- | --- | --- |
| `name` | string | `"cliente_id"`, `"amount"` | Sim | Nome físico da coluna no banco. Caracteres inválidos são removidos e o nome é convertido para `snake_case`. |
| `type` | string | `"string"`, `"integer"`, `"decimal"`, `"enum"` | Sim | Tipo da coluna. Adicione `?` para aceitar nulo, por exemplo `"integer?"`. |
| `relation` | string | `"name"`, `"title"` | Para foreign keys | Em campos `*_id`, define a coluna textual exibida do registro relacionado. |
| `format` | string | `"hide"`, `"currency"`, `"cpf"`, `"cnpj"`, `"phone"`, `"cep"`, `"show"` | Não | Controla exibição, máscaras e geração de dados fake. |
| `options` | array/string | `["low","medium","high"]` | Para enum | Lista de opções aceitas quando `type` for `enum`. |
| `show_in_search` | boolean/string | `true`, `false` | Não | Sobrescreve se o campo entra na busca global do módulo. |

### Tipos suportados

O parser aceita os seguintes tipos:

- `string`
- `integer` ou atalho `int`
- `boolean` ou atalho `bool`
- `text` ou atalho `txt`
- `decimal`
- `float`
- `date`
- `datetime`
- `timestamp`
- `json`
- `biginteger`
- `enum`
- `money` como atalho para `decimal` com formato `currency`

Se um tipo desconhecido for informado, o campo será tratado como `string`.

### Campos nullable

Adicione `?` ao final do tipo:

```json
{"name":"description","type":"text?"}
```

Para foreign keys nullable, a migration usa `nullable()` e `nullOnDelete()`.

## Formatos suportados

| Format | Efeito principal |
| --- | --- |
| `hide` | Oculta o campo no schema automático e também do formulário gerado. |
| `show` | Força exibição de campos que normalmente ficariam ocultos, como `id`. |
| `currency` | Marca o campo como monetário e gera valores fake com casas decimais. |
| `cpf` | Marca o campo para máscara/semântica de CPF e gera 11 dígitos na factory. |
| `cnpj` | Marca o campo para máscara/semântica de CNPJ e gera 14 dígitos na factory. |
| `phone` | Marca o campo para telefone e gera dígitos fake. |
| `cep` | Marca o campo para CEP e gera 8 dígitos fake. |

## Passo a passo prático: Projetos e Tarefas

Vamos criar dois módulos:

1. `Project`, que pertence a um usuário.
2. `Task`, que pertence a um projeto.

A ordem é importante: gere sempre o módulo pai antes do módulo filho.

### Passo 1: gerar o módulo pai `Project`

```bash
php artisan make:module Project --fields='[{"name":"user_id","type":"integer","relation":"name"},{"name":"name","type":"string"},{"name":"status","type":"enum","options":["planned","in_progress","completed"]}]'
```

O que acontece:

- A migration cria `user_id` como foreign key para `users`.
- A migration cria `status` como enum com default igual à primeira opção: `planned`.
- O model recebe campos preenchíveis, casts e relação `user()`.
- A factory cria registros com usuário existente ou uma factory relacionada.
- O controller injeta dados relacionados e opções de enum para a tela.
- O frontend usa o schema para montar tabela, filtros, busca e formulário.

### Passo 2: gerar o módulo filho `Task`

```bash
php artisan make:module Task --fields='[{"name":"project_id","type":"integer","relation":"name"},{"name":"title","type":"string"},{"name":"priority","type":"enum","options":["low","medium","high"]}]'
```

O que acontece:

- A migration cria `project_id` como foreign key para `projects`.
- O model recebe a relação `project()`.
- A listagem consegue exibir o atributo `name` do projeto relacionado.
- A factory usa um `Project` existente ou cria um novo via factory.
- O enum `priority` passa a ter opções válidas para formulário, validação e factory.

### Variação: ocultar `project_id`

Se você realmente quiser ocultar o projeto da interface gerada, use `format: "hide"`:

```bash
php artisan make:module Task --fields='[{"name":"project_id","type":"integer","relation":"name","format":"hide"},{"name":"title","type":"string"},{"name":"priority","type":"enum","options":["low","medium","high"]}]'
```

Atenção: `hide` oculta o campo no schema do frontend. Se a tarefa precisa ser cadastrada manualmente escolhendo um projeto, prefira deixar o campo visível.

### Passo 3: recriar banco e popular dados

Depois de gerar os módulos, rode:

```bash
php artisan migrate:fresh --seed
```

Saída esperada:

```text
Dropping all tables ..................................................... DONE
Running migrations ...................................................... DONE
Seeding database ........................................................ DONE
```

## Exemplos rápidos

### Produto com preço monetário

```bash
php artisan make:module Product --fields='[{"name":"name","type":"string"},{"name":"price","type":"decimal","format":"currency"},{"name":"active","type":"boolean"}]'
```

### Cliente com CPF, telefone e CEP

```bash
php artisan make:module Customer --fields='[{"name":"name","type":"string"},{"name":"cpf","type":"string","format":"cpf"},{"name":"phone","type":"string?","format":"phone"},{"name":"cep","type":"string?","format":"cep"}]'
```

### Evento com descrição opcional

```bash
php artisan make:module Event --fields='[{"name":"name","type":"string"},{"name":"event_date","type":"date"},{"name":"description","type":"text?"}]'
```

## Sintaxe legada com dois pontos

O gerador ainda aceita uma sintaxe curta separada por vírgulas e dois pontos:

```bash
php artisan make:module Product --fields="name:string,price:decimal:null:currency,user_id:int:name"
```

Formato:

```text
nome:tipo:relation:format
```

Apesar de funcionar para casos simples, prefira JSON para campos complexos, especialmente enums, formatos opcionais e valores que podem conflitar com vírgulas.

## O que conferir depois de gerar um módulo

Após rodar `make:module`, revise os arquivos gerados antes de commitar:

- `database/migrations/*_create_<tabela>_table.php`
- `app/Models/<Model>.php`
- `database/factories/<Model>Factory.php`
- `database/seeders/<Model>Seeder.php`
- `app/Http/Controllers/<Model>Controller.php`
- `app/Http/Requests/<Model>/Store<Model>Request.php`
- `app/Http/Requests/<Model>/Update<Model>Request.php`
- `app/Schemas/<Model>Schema.php`
- `resources/js/Pages/<Models>/Index.vue`
- `resources/js/Pages/<Models>/Form.vue`
- `routes/modules/<models>.php`
- `lang/en/<module>.json`

## Troubleshooting

### A migration falhou por foreign key

Verifique se:

- O módulo pai foi criado antes do filho.
- A tabela relacionada existe.
- O nome do campo segue o padrão `<model>_id`, por exemplo `project_id`.
- O nome inferido da tabela está correto. `project_id` aponta para `projects`.

### A listagem mostra ID em vez de nome

Verifique se você informou `relation` com uma coluna textual existente:

```json
{"name":"project_id","type":"integer","relation":"name"}
```

### O enum não foi criado corretamente

Use JSON e informe `options` como array:

```json
{"name":"status","type":"enum","options":["draft","published"]}
```

### O campo sumiu do formulário

Confira se você usou `format: "hide"`. Esse formato oculta o campo da interface gerada.

### O campo não aparece na busca

Use `show_in_search` para controlar explicitamente:

```json
{"name":"internal_code","type":"string","show_in_search":true}
```

## Dica de produtividade

Gere sempre os módulos na ordem das dependências:

1. Tabelas independentes.
2. Módulos pai.
3. Módulos filho.
4. Módulos neto.

Isso mantém as migrations em ordem cronológica correta e evita falhas em `php artisan migrate:fresh --seed`.
