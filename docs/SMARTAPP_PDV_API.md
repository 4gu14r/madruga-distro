# SmartApp PDV API

API REST que o Mini App Android (terminais **Point Smart**) usa para consultar o catálogo e criar pedidos pendentes.

> O Laravel é a **fonte da verdade** de produtos, preços, estoque e pedidos. O app **nunca** envia preço ou quantidade de estoque autoritativos: qualquer preço enviado pelo cliente é ignorado.

| Recurso | Local |
| --- | --- |
| Especificação OpenAPI 3.1 | [`docs/api/openapi.yaml`](api/openapi.yaml) |
| Collection Postman | [`docs/api/postman/SmartApp-PDV.postman_collection.json`](api/postman/SmartApp-PDV.postman_collection.json) |
| Environment Postman | [`docs/api/postman/SmartApp-PDV.local.postman_environment.json`](api/postman/SmartApp-PDV.local.postman_environment.json) |

Base URL: `http://localhost:8000/api/v1` (local) · `https://seu-dominio.com/api/v1` (produção)

---

## Início rápido

1. Emita um token para o terminal:
   ```bash
   php artisan pdv:issue-token caixa@exemplo.com --name="Point Smart 2 - Caixa 01" --days=90
   ```
   O token é mostrado **uma única vez**. Guarde-o em local seguro (no Android, via Android Keystore). Nunca o versione, o embuta no app ou o registre em logs.
2. No Postman, importe a collection e o environment, preencha `token` e execute as pastas **Catálogo** → **Pedidos**.
3. Ou via cURL:
   ```bash
   curl -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
        "http://localhost:8000/api/v1/catalog/products?per_page=20"
   ```

## Autenticação e permissões

Laravel Sanctum, um token por terminal, enviado em todo request:

```http
Authorization: Bearer TOKEN_DO_TERMINAL
Accept: application/json
```

| Ability | Libera |
| --- | --- |
| `catalog:read` | `GET /catalog/categories`, `GET /catalog/products` |
| `sales:write` | `POST /sales/orders` |

O token expira (padrão **90 dias**, de 1 a 365). Envie sempre `Accept: application/json` para receber erros em JSON.

## Endpoints

### `GET /catalog/categories`

Categorias com ao menos um produto ativo, ordenadas por nome.

```json
{ "data": [ { "id": 1, "name": "Bebidas" }, { "id": 2, "name": "Combo" } ] }
```

### `GET /catalog/products`

Catálogo paginado. Produtos **sem estoque continuam na lista** com `is_available: false`: mantenha-os visíveis e desabilite só o botão de adicionar.

| Parâmetro | Descrição |
| --- | --- |
| `q` | Busca por nome do produto ou da categoria (até 100 caracteres) |
| `category_id` | Filtra por categoria existente |
| `per_page` | 1 a 100 (padrão 50) |
| `page` | Página (paginador do Laravel) |

```json
{
  "current_page": 1,
  "data": [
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
  ],
  "last_page": 1,
  "per_page": 50,
  "total": 1
}
```

Continue pedindo páginas até `current_page == last_page`.

**Regras de disponibilidade**

- `sale_price` é uma **string decimal** (`"8.50"`) para evitar erro de ponto flutuante no terminal.
- `available_quantity` = estoque físico − reservas ativas de pedidos `awaiting_payment` ainda não expirados.
- **Combos**: a disponibilidade é limitada pelo componente mais escasso (`floor(disponível / quantidade_por_combo)`). Combo sem composição cadastrada é sempre indisponível.

### `POST /sales/orders`

Cria um pedido **pendente** e **reserva** o estoque. Preços e totais são recalculados pelo servidor.

Headers obrigatórios: `Content-Type: application/json` e `Idempotency-Key: <chave única>` (até 100 caracteres; recomendado UUID v4).

```json
{ "items": [ { "product_id": 42, "quantity": 2 }, { "product_id": 73, "quantity": 1 } ] }
```

| Campo | Regra |
| --- | --- |
| `items` | 1 a 50 itens |
| `items[].product_id` | inteiro ≥ 1, produto existente |
| `items[].quantity` | inteiro de 1 a 500 |

Resposta (`201 Created`):

```json
{
  "data": {
    "public_id": "0b3e6a9e-6f1c-4a6c-a3d1-6c0f0f4f9e21",
    "status": "awaiting_payment",
    "amount": "25.00",
    "expires_at": "2026-12-13T18:30:00-03:00",
    "payment": {
      "description": "MADRUGA-0b3e6a9e-6f1c-4a6c-a3d1-6c0f0f4f9e21",
      "external_reference": "0b3e6a9e-6f1c-4a6c-a3d1-6c0f0f4f9e21"
    }
  }
}
```

Use `payment.external_reference` para conciliar o pagamento com o pedido.

#### Idempotência

- Reenvie a **mesma** `Idempotency-Key` ao repetir o mesmo checkout após timeout ou queda de rede. A API devolve o pedido existente com `200 OK`, sem duplicar pedido nem reserva.
- Gere uma chave nova **apenas** para um novo checkout.
- A chave é única **por token** (terminal).
- ⚠️ O replay devolve o pedido original **sem comparar o corpo** da requisição. Nunca reutilize uma chave com itens diferentes.

#### Reservas de estoque

- A reserva dura `SMARTAPP_ORDER_RESERVATION_MINUTES` (padrão **10**). Reservas expiradas deixam de reduzir a disponibilidade, e um pedido vencido consultado via replay passa a `expired`.
- Combos reservam seus **componentes**.
- Unidades avulsas (lata/long neck) sem saldo podem reservar as **caixinhas/packs** que precisarão ser abertas (regras em `config/pack_conversions.php`).
- Movimentações manuais do sistema web (vendas, ajustes de saída) **não conseguem consumir** estoque reservado.

**Status do pedido:** `awaiting_payment` (reserva ativa) · `expired` (janela vencida).

## Erros

Todos em JSON. Validações seguem o formato padrão do Laravel: `{ "message": "...", "errors": { "campo": ["..."] } }`.

| HTTP | Quando |
| --- | --- |
| `401` | Token ausente, inválido ou expirado |
| `403` | Token sem a ability exigida pela rota |
| `422` | Corpo/parâmetros inválidos, produto inexistente, `Idempotency-Key` ausente/inválida, **estoque insuficiente** |

Exemplo de estoque insuficiente:

```json
{
  "message": "Estoque insuficiente para o produto 42.",
  "errors": { "items": ["Estoque insuficiente para o produto 42."] }
}
```

## Boas práticas para o app Android

- Trate `422` com `errors.items` como "estoque mudou": recarregue o catálogo.
- Em timeout, **repita com a mesma `Idempotency-Key`**.
- Use `expires_at` para exibir a contagem regressiva do pagamento e descartar o pedido ao vencer.
- Não cacheie `available_quantity` por muito tempo: ele muda a cada reserva.

## Escopo atual e próximos passos

Esta etapa cria **pedidos pendentes**. Ainda **não** faz parte dela: confirmar pagamento, gerar a venda final (`Transition`), baixar o estoque físico, limpar reservas expiradas. Falta também a integração com o Mercado Pago (verificação de status e finalização idempotente do pedido).

## Manutenção da documentação

O `openapi.yaml` é a fonte da verdade. Ao alterar rotas, validações ou respostas da API:

1. Atualize o `openapi.yaml` e este guia.
2. Ajuste os testes da collection Postman, se o contrato mudar.
3. Valide a spec: `npx @redocly/cli lint docs/api/openapi.yaml`.
4. Para visualizar localmente: `npx @redocly/cli preview-docs docs/api/openapi.yaml`.

Os testes automatizados da API estão em `tests/Feature/SmartAppCatalogApiTest.php` e `tests/Feature/SmartAppSalesApiTest.php`.
