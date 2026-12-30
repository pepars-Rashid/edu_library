# Edu Library API Documentation

Base URL: `http://127.0.0.1:8000/api`

## Conventions

- Send `Accept: application/json` on every request.
- Send `Content-Type: application/json` on `POST` / `PUT` requests with a body.
- Optional language header: `Accept-Language: ar` or `en` (defaults to `ar`).
- Protected routes require `Authorization: Bearer <token>` (Laravel Sanctum, token lifetime 7 days).
- Error responses use `{ "success": false, "message": "...", "errors": {...} }`.
- Success responses use `{ "success": true, "message": "...", ... }`.
- Ready-to-run requests are split by feature in the `.http` files at the workspace root.

## Authentication

| Method | Endpoint | Access | Description |
| --- | --- | --- | --- |
| POST | `/signup` | Public | `name` (max 50), `phone` (strict Syrian format `09XXXXXXXX`), `password` (min 6). Creates a regular user with `deposit = 0`. Returns token + user. |
| POST | `/login` | Public | `phone`, `password`. Returns token + user (including `deposit`). |
| POST | `/logout` | Authenticated | Revokes the current Sanctum token. |
| GET | `/user` | Authenticated | Returns the authenticated user (including `deposit`; `null` for admins). |

## Catalog (Authenticated)

| Method | Endpoint | Query | Description |
| --- | --- | --- | --- |
| GET | `/main` | `available_only` (optional bool) | Active books. |
| GET | `/categories` | `search` / `name` / `query` (optional) | Categories with search. |
| GET | `/search` | `category_id`, `name` or `query`, `category_name`, `available_only` (optional bool) | Search active books. `available_only=1` returns only books with `active_quantity > 0`. |
| GET | `/details` | `book_id` (required) | Book details including `author` and `category`. |

Book objects include `price` (borrowing price for a single copy), `quantity` (total physical copies), `active_quantity` (available to borrow), and `borrowed_quantity` (currently borrowed). The invariant `quantity = active_quantity + borrowed_quantity` is maintained.

## Favorites (Authenticated)

| Method | Endpoint | Body | Description |
| --- | --- | --- | --- |
| GET | `/favorite` | - | Current user's favorite books. |
| POST | `/favorite/add` | `book_id` | Add favorite (`409` if already added). |
| POST | `/favorite/delete` | `book_id` | Remove favorite (`404` if not in favorites). |

## Deposit (Admin only)

Regular users start with `deposit = 0` on signup. Admin users always have `deposit = null`. There is no online payment system: admins recharge a user's deposit when the user pays in person at the library.

| Method | Endpoint | Access | Body | Description |
| --- | --- | --- | --- | --- |
| GET | `/users/read` | Admin | Query: `role`, `search` | Lists users including `deposit`. |
| POST | `/users/recharge` | Admin | `user_id` (required), `amount` (required numeric > 0) | Adds `amount` to a regular user's deposit. Returns `422` for admins or invalid amount. |

## Orders (Authenticated)

### Order statuses (only 3 values)

| Value | Name | Meaning |
| --- | --- | --- |
| `1` | `Preparing` | Initial status. Payment from `deposit` is taken and book quantities are reserved at creation. New items may still be added while `Preparing`. |
| `2` | `Received` | Books handed to borrower (`picked_up_at` is set). |
| `3` | `Completed` | Set automatically once every item in the order has `is_returned = true`. |

Status inputs accept numeric `1..3` or case-insensitive names (`preparing`, `received`, `completed`). There is no cancellation or deletion of items.

### Endpoints

| Method | Endpoint | Access | Description |
| --- | --- | --- | --- |
| GET | `/orders` | Authenticated | List the current user's orders. Optional `status` filter. |
| GET | `/orders/read` | Authenticated | Current user's order by `order_id`. |
| POST | `/orders/add` | Authenticated | Create an order. Validates availability and deposit for the entire order. |
| POST | `/orders/items/add` | Authenticated | Add one new item to a `Preparing` order, paying from `deposit`. |
| PUT (or POST) | `/orders/update` | Authenticated | Update `due_date` (owner, only while `Preparing`); admins may also update `status` and `is_paid`. Sending `items` is rejected (`422`). |
| GET | `/admin/orders/read` | Admin | List all orders (optional `status` / `order_id`). |
| POST | `/orders/return` | Admin | Return the whole order (`order_id` only), one item (`item_id`), or specific items (`item_ids`). |
| POST | `/orders/items/return` | Admin | Alias of `/orders/return`. |

### Create order: `POST /orders/add`

```json
{
  "due_date": "2027-01-01",
  "reserved_at": "2026-12-23 10:00:00",
  "items": [
    { "book_id": 1, "due_date": "2027-01-05" },
    { "book_id": 2 }
  ]
}
```

Rules:

- `items` is required with at least one item. Each item represents **1 borrowed copy**; `quantity` must be `1` or omitted.
- Duplicate `book_id` entries in the same order are rejected with `422`.
- **Availability check:** every requested book must be active and have `active_quantity >= 1`. If any book is unavailable, the **entire order is rejected** with `409` and the localized unavailable book name(s) in `message` and `errors.unavailable_books`.
- **Deposit check:** the user's `deposit` must cover the sum of `books.price` for all items. Otherwise the **entire order is rejected** with `422`.
- If both checks pass, the full cost is deducted from `deposit`, `active_quantity` is decremented by 1 and `borrowed_quantity` is incremented by 1 for each book, and `is_paid = true`.
- `borrow_price` is captured from the book's current `price`; `status` is always `1` (`Preparing`).
- Each item's `due_date` defaults to the order-level `due_date` (or `reserved_at + 14 days` when omitted). `borrow_orders.due_date` stores the latest item `due_date`. Due dates must not precede `reserved_at` date.

### Add item while `Preparing`: `POST /orders/items/add`

```json
{
  "order_id": 5,
  "book_id": 3,
  "due_date": "2027-01-12"
}
```

Rules:

- Only allowed while the order is `Preparing (1)` (otherwise `400`).
- Same availability and deposit checks as order creation (unavailable book name returned on `409`, insufficient deposit on `422`).
- Duplicate book already in the order is rejected with `409`.
- On success, the book's price is deducted from `deposit`, `active_quantity` / `borrowed_quantity` are updated, and the item is created with `is_returned = false`.
- Added items cannot be deleted or cancelled; `/orders/update` forbids sending `items`.

### Returning items: `POST /orders/return` or `POST /orders/items/return`

```json
{
  "order_id": 5,
  "item_id": 8
}
```

- Admin only. Omit `item_id` / `item_ids` to return the **whole order** at once; send `item_id` (single) or `item_ids` (multiple) to return **one by one**.
- Returning an item sets `borrowing_items.is_returned = true`, increments `books.active_quantity` by 1, and decrements `books.borrowed_quantity` by 1. Already-returned items are skipped (idempotent).
- Once all items in the order have `is_returned = true`, `borrow_orders.status` becomes `3` (`Completed`).

### Update order: `PUT /orders/update`

```json
{
  "order_id": 5,
  "due_date": "2027-01-10",
  "status": "received",
  "is_paid": true
}
```

- `due_date` can only be modified while `Preparing (1)` by the order owner or an admin.
- `status` and `is_paid` changes are admin only (`403` for regular users).
- Transitions: `Preparing -> Received` sets `picked_up_at`; target `Completed` is allowed only when every item has `is_returned = true` (otherwise `422`); backward transitions return `400`. Same-status updates are idempotent.

### Order response shape

```json
{
  "success": true,
  "order": {
    "order_id": 5,
    "user_id": 2,
    "status": 1,
    "status_name": "Preparing",
    "due_date": "2027-01-12",
    "is_paid": true,
    "reserved_at": "2026-12-23 10:00:00",
    "picked_up_at": null,
    "items": [
      {
        "item_id": 8,
        "order_id": 5,
        "book_id": 1,
        "is_returned": false,
        "due_date": "2027-01-05",
        "borrow_price": 45,
        "book": {
          "book_id": 1,
          "name": "Children of the Alley",
          "price": 45,
          "quantity": 3,
          "active_quantity": 2,
          "borrowed_quantity": 1,
          "is_active": true
        },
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
| GET | `/books/read` | Query: `search`, `is_active`, `available_only` (filters `active_quantity > 0`) |
| POST | `/books/write` | `name_ar`, `name_en` (max 200), `description_ar`, `description_en` (max 1000), `price`, `author_id`, `category_id`, `quantity` (optional total copies, default 1), `active_quantity` (optional available copies, defaults to `quantity`), `is_active` (optional) |
| PUT | `/books/update` | `book_id` required, plus any writable field above. Setting `quantity` adjusts `active_quantity` while preserving `borrowed_quantity`; setting `active_quantity` recomputes `quantity = active_quantity + borrowed_quantity`. |
| POST | `/books/delete` | `book_id`. Returns `409` if the book has borrowing history. |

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

## Validation Limits (aligned with migrations)

- `categories.name_ar`, `categories.name_en`: max 20
- `books.name_ar`, `books.name_en`: max 200
- `books.description_ar`, `books.description_en`: max 1000
- `authors.bio_ar`, `authors.bio_en`: max 1000
- `users.name`: max 50
- `users.phone`: string, exactly 10 chars, `^09[0-9]{8}$`
