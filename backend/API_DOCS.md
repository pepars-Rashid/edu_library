# Edu Library API (Mobile)

Base URL: `http://127.0.0.1:8000/api`

## Conventions

- Headers: `Accept: application/json`, `Accept-Language: en|ar` (or `lang: en|ar`, default `ar`). The resolved language is returned in response headers (`Content-Language`, `X-App-Language`), not in JSON bodies.
- Auth: `Authorization: Bearer <token>` (Sanctum personal access token). `/login` and `/signup` return the token plus the user's `role` and `role_name`.
- JSON: every response includes `success` and `status_code`; errors include `message` and may include `errors`.
- Success: `{"success": true, "status_code": 200, ...}` (or `201` for creates). Error: `{"success": false, "status_code": 4xx/5xx, "message": "...", "errors": {...}}`.
- Auth errors: missing/invalid/expired token -> `401` with `{"success": false, "status_code": 401, "message": "Unauthenticated"}`. Non-admin on admin routes -> `403`.
- Validation errors: `422` with field messages. Business-rule errors use `ApiException` (e.g. unavailable books `409`, insufficient deposit `422`).

## Auth

| Method | Endpoint | Body | Notes |
| --- | --- | --- | --- |
| POST | `/signup` | `name`, `phone` (Syrian `09XXXXXXXX`), `password` | Creates user with role `user` and `deposit = 0`. Returns token + `user` (includes `role`/`role_name`/`deposit`). |
| POST | `/login` | `phone`, `password` | Returns token + `user` (includes `role`/`role_name`/`deposit`). |
| POST | `/logout` | - | Requires auth. Revokes current token. |
| GET | `/user` | - | Requires auth. Returns `{user}`. |

## Catalog (Authenticated)

| Method | Endpoint | Query / Body | Notes |
| --- | --- | --- | --- |
| GET | `/main` | `available_only` (optional bool) | Active books. `available_only=1` returns only books with `active_quantity > 0`. |
| GET | `/categories` | `search` / `name` / `query` (optional) | Categories (localized), with optional name search. |
| GET | `/search` | `category_id`, `name` or `query`, `category_name`, `available_only` (optional bool) | Search active books. |
| GET | `/details` | `book_id` (required) | Book details (includes author). |

Book objects include `price`, `active_quantity` (available to borrow now), and `borrowed_quantity` (currently borrowed). There is no total `quantity` column.

## Favorites (Authenticated)

| Method | Endpoint | Body | Notes |
| --- | --- | --- | --- |
| GET | `/favorite` | - | List favorite books. |
| POST | `/favorite/add` | `book_id` | Add to favorites. |
| POST | `/favorite/delete` | `book_id` | Remove from favorites. |

## Orders (Authenticated)

Order status values:

| Value | Name | Meaning |
| --- | --- | --- |
| `1` | `Preparing` | Created, stock reserved, deposit deducted. Items may be added. |
| `2` | `Sending` | Handed to external delivery (no delivery tracking stored). |
| `3` | `Received` | User received the full order. |
| `4` | `Completed` | Whole order returned to library; borrowed quantities released. |

`BorrowingItem` fields: `item_id`, `order_id`, `book_id`, `quantity`, `borrow_price`, `book`, `created_at`. No per-item due date and no per-item return flag.

| Method | Endpoint | Auth | Notes |
| --- | --- | --- | --- |
| GET | `/orders` | Authenticated | List own orders (`status` optional: `1..4` or name). |
| GET | `/orders/read` | Authenticated | Get one own order by `order_id`. |
| POST | `/orders/add` | Authenticated | Create order (atomic). |
| POST | `/orders/items/add` | Authenticated | Add a book/quantity to a `Preparing` order (atomic). |
| PUT/POST | `/orders/update` | Authenticated | User: update `due_date` only while `Preparing`. Admin: status/is_paid transitions. `items` is prohibited. |
| GET | `/admin/orders/read` | Admin | List all orders or one by `order_id`. |
| POST | `/orders/complete` | Admin | Mark a `Received` order as `Completed` and release all borrowed quantities (whole-order only). |
| POST | `/users/recharge` | Admin | Recharge a regular user's deposit. |

### Create order: `POST /orders/add`

Body:
```json
{
  "due_date": "2026-12-10",
  "items": [
    { "book_id": 1, "quantity": 2 },
    { "book_id": 2, "quantity": 1 }
  ]
}
```

Rules:
- `items` is required. Each item needs `book_id` and optional `quantity` (>=1, default 1). Duplicate `book_id` in the same order is rejected.
- Order has one due date (`due_date`, defaults to +14 days from reservation). No per-item receive/return dates.
- **Availability check:** for every item, book must be active and `active_quantity >= requested quantity`. If any is insufficient/unavailable, the **entire order is rejected** with `409` and localized unavailable book name(s) in `message` and `errors.unavailable_books`; no order is created and no stock/deposit changes.
- **Deposit check:** total cost is `sum(price * quantity)`. If `deposit < total_cost`, reject with `422` and no side effects.
- On success (single DB transaction): create order as `Preparing (1)`, deduct full cost from deposit, reserve stock (`active_quantity -= quantity`, `borrowed_quantity += quantity`), set `is_paid = true`.

### Add item while `Preparing`: `POST /orders/items/add`

Body:
```json
{ "order_id": 10, "book_id": 3, "quantity": 1 }
```

Rules:
- Only while order status is `Preparing`; otherwise `400`.
- Same atomic checks: book active, enough `active_quantity`, sufficient deposit for added copies, no duplicate `book_id` in same order.
- On success: deduct added cost, reserve added quantity, create borrowing item. No item deletion/cancellation.

### Status updates: `PUT|POST /orders/update`

Body (admin): `order_id`, optional `status` (`1..4` or name), optional `is_paid`, optional `due_date` (only while `Preparing`).

Valid transitions:
- `Preparing -> Sending`
- `Sending -> Received` (sets `picked_up_at` if missing)
- `Received -> Completed` (releases all borrowed quantities)

Invalid/backward transitions return `400`. `Completed` releases stock exactly once; repeating completion is idempotent.

### Complete whole order: `POST /orders/complete` (admin)

Body:
```json
{ "order_id": 10 }
```
Returns the whole order to the library: allowed only from `Received`, sets status `Completed`, and releases each item's quantity back to `active_quantity` / `borrowed_quantity`. No item-level return endpoint.

### Deposit recharge: `POST /users/recharge` (admin)

Body:
```json
{ "user_id": 5, "amount": 100.50 }
```
Admin-only. Rejects non-admin callers (`403`), admin targets (`422`), and non-positive amounts (`422`). Regular users start at `deposit = 0`; admins have `deposit = null`.

## Admin Catalog

| Method | Endpoint | Notes |
| --- | --- | --- |
| GET | `/books/read` | Query: `search`, `is_active`, `available_only`. |
| POST | `/books/write` | `name_ar`, `name_en`, `description_ar`, `description_en`, `price`, `author_id`, `category_id`, `active_quantity` (optional, default 1), `is_active` (optional). |
| PUT | `/books/update` | `book_id` plus writable fields (`active_quantity` supported; `borrowed_quantity` preserved). |
| POST | `/books/delete` | `book_id` (blocked if borrowing history exists). |
| GET/POST/PUT/POST `/categories/*` | standard category CRUD | Admin only. |
| GET/POST/PUT/POST `/authors/*` | standard author CRUD | Admin only. |
| GET | `/users/read` | Admin list/search users (includes `deposit`, `role`, `role_name`). |

## Response Example (Order)

```json
{
  "success": true,
  "status_code": 201,
  "message": "Order created successfully",
  "order": {
    "order_id": 10,
    "user_id": 5,
    "status": 1,
    "status_name": "Preparing",
    "due_date": "2027-01-15",
    "is_paid": true,
    "reserved_at": "2026-12-01 10:00:00",
    "picked_up_at": null,
    "items": [
      {
        "item_id": 100,
        "order_id": 10,
        "book_id": 1,
        "quantity": 2,
        "borrow_price": 20.0,
        "created_at": "2026-12-01 10:00:00",
        "book": { "book_id": 1, "name": "...", "active_quantity": 3, "borrowed_quantity": 2 }
      }
    ]
  }
}
```
