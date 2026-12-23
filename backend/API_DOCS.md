# Edu Library API Documentation

Base URL: `http://127.0.0.1:8000/api`

## Conventions

- Send `Accept: application/json` on every request.
- Send `Content-Type: application/json` on `POST` / `PUT` requests with a body.
- Optional language header: `Accept-Language: ar` or `en` (defaults to `ar`).
- Protected routes require `Authorization: Bearer <token>` (Laravel Sanctum, token lifetime 7 days).
- Error responses use `{ "success": false, "message": "...", "errors": {...} }` (validation errors include `errors`).
- Success responses use `{ "success": true, "message": "...", ... }`.

## Authentication

| Method | Endpoint | Access | Description |
| --- | --- | --- | --- |
| POST | `/signup` | Public | `name` (max 50), `phone` (strict Syrian format `09XXXXXXXX`), `password` (min 6). Returns token + user. |
| POST | `/login` | Public | `phone`, `password`. Returns token + user. |
| POST | `/logout` | Authenticated | Revokes the current Sanctum token. |
| GET | `/user` | Authenticated | Returns the authenticated user. |

## Catalog (Authenticated)

| Method | Endpoint | Query | Description |
| --- | --- | --- | --- |
| GET | `/main` | `available_only` (optional bool) | Active books. |
| GET | `/categories` | `search` / `name` / `query` (optional), matches `name_ar` / `name_en` | Categories with search. |
| GET | `/search` | `category_id`, `name` or `query`, `category_name`, `available_only` (optional bool) | Search active books. `available_only=1` returns only books with `quantity > 0`. Returns `404` if `category_id` does not exist. |
| GET | `/details` | `book_id` (required) | Book details including `author` and `category`. |

All book objects include `quantity`:
`book_id`, `author_id`, `category_id`, `name`, `description`, `price`, `quantity`, `is_active`, `category`, and `author` (details only).

## Favorites (Authenticated)

| Method | Endpoint | Body | Description |
| --- | --- | --- | --- |
| GET | `/favorite` | - | Current user's favorite books. |
| POST | `/favorite/add` | `book_id` | Add favorite (`409` if already added). |
| POST | `/favorite/delete` | `book_id` | Remove favorite (`404` if not in favorites). |

## Orders (Authenticated)

### Order statuses (only 3 values)

| Value | Name | Meaning | Stock effect |
| --- | --- | --- | --- |
| `1` | `Preparing` | Initial status. Stock is checked but **not** deducted. | None |
| `2` | `Received` | Books handed to borrower. | `books.quantity` deducted by item quantities |
| `3` | `Completed` | Books returned. | `books.quantity` restored by item quantities |

Status inputs accept numeric `1..3` or case-insensitive names (`preparing`, `received`, `completed`).
Anything else (`4`, `cancelled`, unknown text, floats, etc.) returns `422` with `success: false`.
There is no cancellation endpoint or `Cancelled` status.

### Endpoints

| Method | Endpoint | Access | Description |
| --- | --- | --- | --- |
| GET | `/orders` | Authenticated | List the current user's orders. Optional `status` filter (`1..3` or name). |
| GET | `/orders/read` | Authenticated | Current user's order by `order_id` (`403` if it belongs to another user, `404` if missing). |
| POST | `/orders/add` | Authenticated | Create order. Always starts at `Preparing (1)`. |
| PUT (or POST) | `/orders/update` | Authenticated | Update items / `due_date` (owner, only while `Preparing`); admins may also update any order, `status`, and `is_paid`. `POST /orders/items/add` is an alias of update. |

### Create order: `POST /orders/add`

Request body:

```json
{
  "due_date": "2027-01-01",
  "reserved_at": "2026-12-23 10:00:00",
  "items": [
    { "book_id": 1, "quantity": 2, "due_date": "2027-01-05" },
    { "book_id": 2, "quantity": 1 }
  ]
}
```

Rules:

- `items` is required and must have at least one item.
- Each item requires `book_id`; `quantity` defaults to `1` (minimum `1`). Use `quantity` for multiple copies.
- Duplicate `book_id` entries inside the same `items` array are rejected with `422`.
- Each book must exist (`404`), be active (`422` if inactive), and have `book.quantity >= requested quantity` (`409` if insufficient). Stock is **not deducted** at creation.
- `borrow_price` is captured from the book's current `price`.
- `status` is always `1` (`Preparing`).

### Due date handling

- `borrow_orders.due_date` is nullable and acts as the order-level default/fallback.
- On creation, if `due_date` is sent at the order root, it is applied to every item missing its own `due_date`.
- Items with their own `due_date` keep it; each item's `due_date` is stored in `borrowing_items.due_date`.
- `borrow_orders.due_date` is set to the latest item `due_date`.
- If no due date is supplied at all, the default is `reserved_at + 14 days`.
- `due_date` values must not be before the `reserved_at` date (`422`).
- On update, if root `due_date` is sent, it applies to items with no due date; when no items are sent, it also replaces item due dates that matched the previous order-level `due_date`. The order's `due_date` is then recomputed as the latest item `due_date`.

### Update order: `PUT /orders/update`

Request body:

```json
{
  "order_id": 5,
  "items": [
    { "book_id": 1, "quantity": 1 },
    { "book_id": 3, "quantity": 2, "due_date": "2027-01-12" }
  ],
  "due_date": "2027-01-10",
  "status": "received",
  "is_paid": true
}
```

Rules:

- `items` and `due_date` can only be modified while the order is `Preparing (1)`. Sending either on a `Received` or `Completed` order returns `400`.
- **Chosen items behavior (upsert keyed by `book_id`):**
  - Duplicate `book_id` entries inside the same payload are rejected with `422`.
  - If a sent `book_id` already exists on the order, that item's `quantity` and `due_date` are updated to the sent values (the sent `quantity` is the new total for that book, not an increment).
  - If a sent `book_id` is new to the order, a new item row is created using the current book price.
  - Items omitted from the payload remain on the order.
  - Stock is re-checked against `book.quantity` for every sent item (`409` if insufficient).
- `status` and `is_paid` changes are **admin only** (`403` if a normal user sends either key).
- Non-admins may only update their own orders (`403` otherwise). Admins can update any order.

### Status transition rules

Transitions are compared against the order's previous status, all inside a DB transaction with sorted `lockForUpdate()` locks on affected books:

| From | To | Result |
| --- | --- | --- |
| `Preparing (1)` | `Received (2)` | Admin only. Re-checks `book.quantity >= item.quantity` for every item (`409` if insufficient), then deducts each item's quantity. Sets `picked_up_at` if unset. |
| `Received (2)` | `Completed (3)` | Admin only. Restores each item's quantity to `books.quantity`. |
| `Preparing (1)` | `Completed (3)` | Rejected `422` (`success: false`) so stock is never restored without being deducted first. |
| Same status | Same status | Idempotent stock no-op (no double deduction/restoration). Admins can safely toggle `is_paid`. |
| `Received (2)` | `Preparing (1)` | Rejected `400`. |
| `Completed (3)` | `Preparing (1)` or `Received (2)` | Rejected `400`. |

### Order response shape

```json
{
  "success": true,
  "language": "en",
  "order": {
    "order_id": 5,
    "user_id": 2,
    "status": 1,
    "status_name": "Preparing",
    "due_date": "2027-01-12",
    "is_paid": false,
    "reserved_at": "2026-12-23 10:00:00",
    "picked_up_at": null,
    "items": [
      {
        "item_id": 8,
        "order_id": 5,
        "book_id": 1,
        "quantity": 1,
        "due_date": "2027-01-05",
        "book": {
          "book_id": 1,
          "author_id": 1,
          "category_id": 1,
          "name": "Children of the Alley",
          "description": "...",
          "price": 45,
          "quantity": 3,
          "is_active": true,
          "category": { "id": 1, "name": "Novels" }
        },
        "borrow_price": 45,
        "created_at": "2026-12-23 10:00:00"
      }
    ],
    "created_at": "2026-12-23 10:00:00",
    "updated_at": "2026-12-23 10:00:00"
  }
}
```

## Admin API

All routes below require `Authorization: Bearer <admin-token>` and return `403` for non-admin users.

### Books

| Method | Endpoint | Body / Query |
| --- | --- | --- |
| GET | `/books/read` | Query: `search`, `is_active`, `available_only` |
| POST | `/books/write` | `name_ar`, `name_en` (max 200), `description_ar`, `description_en` (max 1000), `price`, `author_id`, `category_id`, `quantity` (optional int min 0 max 500, default 1), `is_active` (optional) |
| PUT | `/books/update` | `book_id` required, plus any writable field above; `quantity = 0` is allowed |
| POST | `/books/delete` | `book_id`. Returns `409` with a hint to set `is_active = false` if the book has borrowing history. |

### Categories

| Method | Endpoint | Body / Query |
| --- | --- | --- |
| GET | `/categories/read` | Query: `locale` (`ar`/`en`), `search` |
| POST | `/categories/write` | `name_ar`, `name_en` (max 20), `is_active` (optional) |
| PUT | `/categories/update` | `category_id` required, plus optional fields above |
| POST | `/categories/delete` | `category_id`. Returns `409` if the category has books. |

### Authors

| Method | Endpoint | Body / Query |
| --- | --- | --- |
| GET | `/authors/read` | Query: `locale` (`ar`/`en`), `search` |
| POST | `/authors/write` | `name_ar`, `name_en` (max 50), `bio_ar`, `bio_en` (max 1000) |
| PUT | `/authors/update` | `author_id` required, plus optional fields above |
| POST | `/authors/delete` | `author_id`. Returns `409` if the author has books. |

### Users

| Method | Endpoint | Query |
| --- | --- | --- |
| GET | `/users/read` | `role` (`1` user / `2` admin), `search` (name or phone) |

### Orders

| Method | Endpoint | Query |
| --- | --- | --- |
| GET | `/admin/orders/read` | Optional `status` filter (`1..3` or name), optional `order_id` to read one order. Returns all users' orders with a `user` object. |
| PUT | `/orders/update` | Same update endpoint as users; admins can update any order and send `status` / `is_paid`. |

## Validation Limits (aligned with migrations)

- `categories.name_ar`, `categories.name_en`: max 20
- `books.name_ar`, `books.name_en`: max 200
- `books.description_ar`, `books.description_en`: max 1000
- `authors.bio_ar`, `authors.bio_en`: max 1000
- `users.name`: max 50
- `users.phone`: string, exactly 10 chars, `^09[0-9]{8}$`
