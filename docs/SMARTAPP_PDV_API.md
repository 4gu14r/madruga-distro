# SmartApp PDV — API do catálogo

Esta primeira etapa disponibiliza somente leitura para o aplicativo nativo da Point Smart 2. O Laravel continua sendo a fonte oficial dos produtos, preços e estoque.

## Autenticação

Cada terminal deve usar seu próprio token Sanctum. O token tem validade configurável (padrão: 90 dias) e a habilidade exclusiva `catalog:read`.

Emita o token no servidor:

```bash
php artisan pdv:issue-token usuario@exemplo.com --name="Point Smart 2 - Caixa 01" --days=90
```

O comando exibe o token uma única vez. Guarde-o com segurança no terminal; não o inclua no código-fonte, logs ou repositório.

Envie o token nas requisições:

```http
Authorization: Bearer SEU_TOKEN
Accept: application/json
```

Tokens sem a habilidade `catalog:read`, expirados ou revogados não acessam estes endpoints.

## Endpoints

### `GET /api/v1/catalog/categories`

Retorna as categorias que possuem ao menos um produto ativo. Categorias sem produtos não aparecem.

Exemplo:

```json
{
  "data": [
    { "id": 1, "name": "Bebidas" },
    { "id": 2, "name": "Petiscos" }
  ]
}
```

### `GET /api/v1/catalog/products`

Retorna produtos ativos, inclusive os sem estoque. Itens indisponíveis devem continuar visíveis na interface, mas desabilitados para inclusão no carrinho.

Parâmetros opcionais:

| Parâmetro | Descrição |
| --- | --- |
| `q` | Busca pelo nome do produto ou da categoria (até 100 caracteres). |
| `category_id` | Filtra por uma categoria ativa. |
| `per_page` | Itens por página (padrão 50; mínimo 1; máximo 100). |

Exemplo: `GET /api/v1/catalog/products?q=cerveja&category_id=1&per_page=50`

Exemplo de item:

```json
{
  "id": 42,
  "name": "Refrigerante",
  "category": { "id": 1, "name": "Bebidas" },
  "sale_price": "8.50",
  "is_combo": false,
  "available_quantity": 12,
  "is_available": true,
  "availability": "available",
  "components": []
}
```

Campos:

- `sale_price` é enviado como texto decimal para não introduzir arredondamentos de ponto flutuante no terminal.
- `available_quantity` é a quantidade máxima de unidades que pode ser vendida no momento.
- `is_available` informa se há ao menos uma unidade disponível.
- `availability` será `available` ou `out_of_stock`.
- `components` contém os componentes de um combo; para outros produtos é uma lista vazia.

Para combos, a quantidade disponível é calculada a partir do componente mais limitante: para cada componente, divide-se o estoque disponível pela quantidade exigida por combo e utiliza-se o menor resultado inteiro. Combo sem composição cadastrada é indisponível.

A resposta de produtos usa a paginação padrão do Laravel (`data`, `links` e `meta`). A API não recebe preço nem quantidade de estoque do aplicativo nesta etapa.

## Segurança e escopo desta etapa

- Rotas protegidas por `auth:sanctum` e `catalog:read`.
- Preços e disponibilidade são calculados no servidor.
- Não há endpoints de criação de venda, alteração de preço ou movimentação de estoque ainda.
- A confirmação de pagamento e a baixa de estoque serão implementadas em uma etapa separada, com proteção contra requisições duplicadas.
