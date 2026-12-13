# SmartApp PDV API

The Laravel application is the source of truth for products, prices, inventory, pending orders, and payment state. The Android Mini App must never submit authoritative prices or stock quantities.

## Authentication

Each Point Smart terminal must use its own Sanctum token. The token has a configurable expiration period (90 days by default) and receives these abilities:

- `catalog:read` — access catalog categories and products.
- `sales:write` — create pending orders and reserve inventory.

Issue a terminal token on the Laravel server:

```bash
php artisan pdv:issue-token cashier@example.com --name="Point Smart 2 - Register 01" --days=90
```

The command displays the token once. Store it securely on the terminal. Never commit it to source control or include it in logs.

Send the token with every API request:

```http
Authorization: Bearer TERMINAL_TOKEN
Accept: application/json
```

Order creation also requires a JSON content type and an idempotency key:

```http
Content-Type: application/json
Idempotency-Key: <unique-checkout-key>
```

Use the same idempotency key when retrying the same checkout after a timeout or network failure. Generate a new key only for a new checkout.

## Catalog endpoints

### `GET /api/v1/catalog/categories`

Returns categories that contain at least one active product. Categories without products are omitted.

Example:

```json
{
  "data": [
    { "id": 1, "name": "Drinks" },
    { "id": 2, "name": "Snacks" }
  ]
}
```

### `GET /api/v1/catalog/products`

Returns active products, including out-of-stock items. The Mini App should keep unavailable products visible but disable their add-to-cart action.

Optional query parameters:

| Parameter | Description |
| --- | --- |
| `q` | Search by product or category name (up to 100 characters). |
| `category_id` | Filter by an active category. |
| `per_page` | Items per page (default 50, minimum 1, maximum 100). |
| `page` | Laravel paginator page number. |

Example:

```http
GET /api/v1/catalog/products?q=soda&category_id=1&per_page=100&page=1
```

Example product:

```json
{
  "id": 42,
  "name": "Soda",
  "category": { "id": 1, "name": "Drinks" },
  "sale_price": "8.50",
  "is_combo": false,
  "available_quantity": 12,
  "is_available": true,
  "availability": "available",
  "components": []
}
```

The products endpoint uses the standard Laravel paginator response, including `data`, `links`, `current_page`, and `last_page`. Clients must continue requesting pages until `current_page` reaches `last_page`.

The `sale_price` field is a decimal string to avoid floating-point rounding. `available_quantity` is the current sellable quantity. Combo availability is derived from its component stock; a combo without a configured composition is unavailable.

## Pending order endpoint

### `POST /api/v1/sales/orders`

Creates a pending order and reserves the required inventory. The backend recalculates prices from the database and validates current stock; any client-provided price is ignored.

Request:

```json
{
  "items": [
    { "product_id": 42, "quantity": 2 },
    { "product_id": 73, "quantity": 1 }
  ]
}
```

Successful response:

```json
{
  "data": {
    "public_id": "order-uuid",
    "status": "awaiting_payment",
    "amount": "25.00",
    "expires_at": "2026-12-13T18:30:00-03:00",
    "payment": {
      "description": "MADRUGA-order-uuid",
      "external_reference": "order-uuid"
    }
  }
}
```

The API returns HTTP `201` when an order is created and `200` when the same idempotency key returns an existing order.

## Inventory reservations

Pending orders reserve the inventory required for their items. Other inventory movements must respect active reservations to prevent overselling. The default reservation window is 10 minutes and can be changed with `SMARTAPP_ORDER_RESERVATION_MINUTES`.

Expired reservations are excluded from available stock calculations. The payment flow must later confirm the payment with Mercado Pago and finalize the order through a separate, idempotent backend operation.

## Security and current scope

- All routes require `auth:sanctum` and the ability appropriate to the operation.
- Prices and sellable quantities are calculated by Laravel.
- The Android app stores the terminal token using Android Keystore encryption; it must not hardcode API tokens or Mercado Pago credentials.
- This stage creates pending orders only. It does not confirm payments, create the final sale transition, or decrement physical stock.
- Mercado Pago SDK integration, payment status verification, order finalization, and reservation cleanup are separate follow-up work.
