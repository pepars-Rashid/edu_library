# توثيق API تطبيق Flutter — Edu Library

كل الـ endpoints الخاصة بتطبيق Flutter موجودة تحت البادئة `/api/flutter`.

---

## الأساسيات

**Base URL:**

| البيئة | الرابط |
| :--- | :--- |
| الكمبيوتر المحلي | `http://127.0.0.1:8000/api/flutter` |
| محاكي Android | `http://10.0.2.2:8000/api/flutter` |
| جهاز حقيقي (نفس الشبكة) | `http://<IP-الكمبيوتر>:8000/api/flutter` |

**الهيدرز المطلوبة:**

| الهيدر | القيمة | متى يُرسل؟ |
| :--- | :--- | :--- |
| `Accept` | `application/json` | مع كل الطلبات (حتى تعود الأخطاء بصيغة JSON) |
| `Content-Type` | `application/json` | مع طلبات `POST` |
| `Accept-Language` | `ar` أو `en` | اختياري — الافتراضي `ar` (ويُقبل الهيدر `lang` كبديل) |
| `Authorization` | `Bearer <token>` | فقط مع الـ endpoints التي تحتاج توكن |

**استجابة 401 Unauthenticated** (عند نقص التوكن أو انتهائه أو بعد تسجيل الخروج):

```json
{
  "success": false,
  "message": "Unauthenticated"
}
```

**المصادقة:** النظام يستخدم **Laravel Sanctum** (Personal Access Token) وليس JWT.
- التوكن يُرجع مرة واحدة عند `signup` أو `login`، وصلاحيته **7 أيام** (`expires_in: 604800` ثانية).
- `logout` يحذف التوكن الحالي فقط.

**رقم الهاتف السوري:**
- يجب إرساله كنص `string` وليس رقماً.
- يتكون من **10 خانات بالضبط**: `09` ثم 8 أرقام (`^09[0-9]{8}$`)، مثال: `"0912345678"`.
- في `signup` يجب أن يكون غير مسجل مسبقاً.

**شكل الردود:**
- النجاح: `{ "success": true, ... }` مع `message` في بعض الـ endpoints.
- خطأ تحقق (422):

```json
{
  "success": false,
  "message": "The given data was invalid.",
  "errors": {
    "phone": ["Phone number must be exactly 10 digits."]
  }
}
```

- التواريخ في الردود نصوص بصيغة `YYYY-MM-DD HH:mm:ss`.
- `Accept-Language` يحدد لغة `name` و`description` و`bio` و`category.name`، والرد يعيد قيمة `language` المختارة.
- لا يوجد pagination حالياً؛ الـ endpoints تعيد القوائم كاملة.

---

## 1) المصادقة (Auth)

### POST `/signup` — عام

**المدخلات:**
- `name` (مطلوب): نص، أقصى طول 50.
- `phone` (مطلوب): نص سوري من 10 خانات (`^09[0-9]{8}$`)، غير مسجل مسبقاً.
- `password` (مطلوب): نص، 6 أحرف على الأقل.

```json
{
  "name": "Ahmad",
  "phone": "0912345678",
  "password": "password123"
}
```

**الخرج (201):**

```json
{
  "success": true,
  "message": "Account created successfully",
  "token": "1|XyZ123abcTokenExample",
  "token_type": "Bearer",
  "expires_in": 604800,
  "user": {
    "user_id": 1,
    "name": "Ahmad",
    "phone": "0912345678",
    "role": 1
  }
}
```

**ملاحظة:** ينشئ الحساب ويعيد التوكن مباشرة. الخطأ 422 يحدث عند فشل التحقق أو تكرار رقم الهاتف (`errors.phone`). قيمة `role`: `1 = User` و`2 = Admin`.

---

### POST `/login` — عام

**المدخلات:**
- `phone` (مطلوب): نص سوري من 10 خانات.
- `password` (مطلوب): نص.

```json
{
  "phone": "0912345678",
  "password": "password123"
}
```

**الخرج (200):**

```json
{
  "success": true,
  "message": "Logged in successfully",
  "token": "2|AbC456defTokenExample",
  "token_type": "Bearer",
  "expires_in": 604800,
  "user": {
    "user_id": 1,
    "name": "Ahmad",
    "phone": "0912345678",
    "role": 1
  }
}
```

**ملاحظة:** يعيد توكن جديد صالحاً 7 أيام. الخطأ 401 (`Invalid phone or password`) عند بيانات دخول خاطئة، و422 إذا كان شكل رقم الهاتف غير صحيح.

---

### POST `/logout` — يحتاج توكن

**المدخلات:** لا يوجد (أرسل فقط الهيدر `Authorization`).

```http
POST /logout
Authorization: Bearer <token>
```

**الخرج (200):**

```json
{
  "success": true,
  "message": "Logged out successfully"
}
```

**ملاحظة:** يحذف التوكن الحالي فقط؛ أي طلب محمي بعده سيعيد 401. إذا كان التوكن غير صالح أصلاً ستحصل على 401.

---

## 2) الكتالوج (يحتاج توكن)

### GET `/main` — يحتاج توكن

**المدخلات:** لا يوجد (فقط `Accept-Language` اختياري).

```http
GET /main
Authorization: Bearer <token>
Accept-Language: ar
```

**الخرج (200):**

```json
{
  "success": true,
  "language": "ar",
  "books": [
    {
      "book_id": 1,
      "author_id": 1,
      "category_id": 1,
      "name": "أولاد حارتنا",
      "description": "رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.",
      "price": 45.0,
      "is_active": true,
      "category": {
        "id": 1,
        "name": "روايات"
      }
    }
  ]
}
```

**ملاحظة:** يعيد الكتب الفعالة فقط (`is_active = true`) مرتبة حسب `book_id`. لا يحتوي على `author` — يظهر `author` فقط في `/details`.

---

### GET `/categories` — يحتاج توكن

**المدخلات:** لا يوجد.

```http
GET /categories
Authorization: Bearer <token>
Accept-Language: ar
```

**الخرج (200):**

```json
{
  "success": true,
  "language": "ar",
  "categories": [
    { "id": 1, "name": "روايات" },
    { "id": 2, "name": "علوم" }
  ]
}
```

**ملاحظة:** يعيد جميع التصنيفات مرتبة حسب `id`. اسم التصنيف مترجم حسب `Accept-Language`.

---

### GET `/search` — يحتاج توكن

**المدخلات (Query Params — كلها اختيارية):**
- `query`: نص للبحث في اسم الكتاب (عربي/إنجليزي) أو اسم التصنيف.
- `name`: بديل عن `query`، ويُستخدم فقط إذا لم يُرسل `query`.
- `category_id`: رقم تصنيف (`integer` أكبر من 0).
- `category_name`: نص للفلترة باسم التصنيف (عربي/إنجليزي).

```http
GET /search?query=أولاد&category_id=1
Authorization: Bearer <token>
Accept-Language: ar
```

**الخرج (200):**

```json
{
  "success": true,
  "language": "ar",
  "books": [
    {
      "book_id": 1,
      "author_id": 1,
      "category_id": 1,
      "name": "أولاد حارتنا",
      "description": "رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.",
      "price": 45.0,
      "is_active": true,
      "category": {
        "id": 1,
        "name": "روايات"
      }
    }
  ]
}
```

**ملاحظة:** يبحث في الكتب الفعالة فقط، ونفس شكل الكتاب كما في `/main`. يعيد 404 (`Category not found`) إذا كان `category_id` غير موجود، و422 إذا كانت القيم غير صالحة.

---

### GET `/details` — يحتاج توكن

**المدخلات (Query):**
- `book_id` (مطلوب): رقم كتاب (`integer` أكبر من 0).

```http
GET /details?book_id=1
Authorization: Bearer <token>
Accept-Language: ar
```

**الخرج (200):**

```json
{
  "success": true,
  "language": "ar",
  "book": {
    "book_id": 1,
    "author_id": 1,
    "category_id": 1,
    "name": "أولاد حارتنا",
    "description": "رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.",
    "price": 45.0,
    "is_active": true,
    "category": {
      "id": 1,
      "name": "روايات"
    },
    "author": {
      "id": 1,
      "name": "نجيب محفوظ",
      "bio": "روائي مصري حائز على جائزة نوبل في الأدب، ومن أبرز أعلام الأدب العربي الحديث."
    }
  }
}
```

**ملاحظة:** هذا الـ endpoint الوحيد الذي يعيد كائن `author` داخل الكتاب. يعيد 404 (`Book not found by ID`) إذا لم يوجد الكتاب، و422 إذا كان `book_id` ناقصاً أو غير صالح.

---

## 3) المفضلة (تحتاج توكن)

### GET `/favorite` — يحتاج توكن

**المدخلات:** لا يوجد.

```http
GET /favorite
Authorization: Bearer <token>
Accept-Language: ar
```

**الخرج (200):**

```json
{
  "success": true,
  "language": "ar",
  "favorites": [
    {
      "book_id": 1,
      "author_id": 1,
      "category_id": 1,
      "name": "أولاد حارتنا",
      "description": "رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.",
      "price": 45.0,
      "is_active": true,
      "category": {
        "id": 1,
        "name": "روايات"
      }
    }
  ]
}
```

**ملاحظة:** يعيد كتب المستخدم المفضلة من الأحدث إلى الأقدم، بنفس شكل كتاب `/main` (بدون `author`). يعيد 401 إذا لم يكن التوكن صالحاً.

---

### POST `/favorite/add` — يحتاج توكن

**المدخلات:**
- `book_id` (مطلوب): رقم كتاب (`integer` أكبر من 0).

```json
{
  "book_id": 1
}
```

**الخرج (200):**

```json
{
  "success": true,
  "message": "Book added to favorites"
}
```

**ملاحظة:** يضيف الكتاب إلى مفضلة المستخدم الحالي. الأخطاء: 422 للتحقق، 404 إذا لم يوجد الكتاب، و409 (`Book already in favorites`) إذا كان موجوداً مسبقاً.

---

### POST `/favorite/delete` — يحتاج توكن

**المدخلات:**
- `book_id` (مطلوب): رقم كتاب (`integer` أكبر من 0).

```json
{
  "book_id": 1
}
```

**الخرج (200):**

```json
{
  "success": true,
  "message": "Book removed from favorites"
}
```

**ملاحظة:** يحذف الكتاب من مفضلة المستخدم الحالي. الأخطاء: 422 للتحقق، و404 إذا لم يوجد الكتاب أو لم يكن موجوداً في المفضلة (`Book not in favorites`).

---

## 4) الطلبات (تحتاج توكن)

> ### 🧩 قبل الطلبات: ما معنى هذه الـ IDs؟
>
> - `order_id`: رقم الطلب نفسه (سلة الحجز) — يظهر في أعلى كل طلب.
> - `item_id`: رقم السطر/النسخة داخل الطلب — يُرسل ضمن `order_item_ids` عند الإلغاء الجزئي.
> - `book_id`: رقم الكتاب العام — يُستخدم في البحث والمفضلة وإضافة الطلب.
> - `book_copy_id`: رقم النسخة الفيزيائية المحددة من الكتاب (الكتاب له عدة نسخ). الطلب يحجز نسخة محددة، ورقمها التسلسلي يظهر في `accession_number`.
>
> ⚠️ حقل `order_id` الموجود داخل كل عنصر في `items[]` هو **مرجع فقط** للطلب الأب، وليس طلباً متداخلاً.
>
> **حالات الطلب (`status`):** `1 = Preparing`، `2 = Received`، `3 = Completed`، `4 = Cancelled` (والاسم الإنجليزي يظهر في `status_name`).
>
> **حالات العنصر (`status`):** `1 = Reserved`، `2 = Cancelled` (والاسم في `status_name`).

---

### GET `/order` — يحتاج توكن

**المدخلات (Query — اختياري):**
- `status`: رقم من `1` إلى `4` أو الاسم الإنجليزي (`preparing`, `received`, `completed`, `cancelled`) دون حساسية لحالة الأحرف.

```http
GET /order?status=1
Authorization: Bearer <token>
Accept-Language: ar
```

**الخرج (200):**

```json
{
  "success": true,
  "language": "ar",
  "orders": [
    {
      "order_id": 1,
      "user_id": 1,
      "status": 1,
      "status_name": "Preparing",
      "due_date": "2026-12-30 00:00:00",
      "is_paid": false,
      "reserved_at": "2026-12-21 10:30:00",
      "picked_up_at": null,
      "items": [
        {
          "item_id": 1,
          "order_id": 1,
          "book_copy_id": 1,
          "book_id": 1,
          "accession_number": "10001",
          "book": {
            "book_id": 1,
            "author_id": 1,
            "category_id": 1,
            "name": "أولاد حارتنا",
            "description": "رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.",
            "price": 45.0,
            "is_active": true,
            "category": {
              "id": 1,
              "name": "روايات"
            }
          },
          "borrow_price": 45.0,
          "status": 1,
          "status_name": "Reserved",
          "created_at": "2026-12-21 10:30:00"
        }
      ],
      "created_at": "2026-12-21 10:30:00",
      "updated_at": "2026-12-21 10:30:00"
    }
  ]
}
```

**ملاحظة:** يعيد طلبات المستخدم الحالي فقط من الأحدث للأقدم، مع كل عناصر الطلب. إذا كان `status` غير صالح يعيد 422 (`Invalid order status filter`).

---

### GET `/order/read` — يحتاج توكن

**المدخلات (Query):**
- `order_id` (مطلوب): رقم الطلب (`integer` أكبر من 0).

```http
GET /order/read?order_id=1
Authorization: Bearer <token>
Accept-Language: ar
```

**الخرج (200):**

```json
{
  "success": true,
  "language": "ar",
  "order": {
    "order_id": 1,
    "user_id": 1,
    "status": 1,
    "status_name": "Preparing",
    "due_date": "2026-12-30 00:00:00",
    "is_paid": false,
    "reserved_at": "2026-12-21 10:30:00",
    "picked_up_at": null,
    "items": [
      {
        "item_id": 1,
        "order_id": 1,
        "book_copy_id": 1,
        "book_id": 1,
        "accession_number": "10001",
        "book": {
          "book_id": 1,
          "author_id": 1,
          "category_id": 1,
          "name": "أولاد حارتنا",
          "description": "رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.",
          "price": 45.0,
          "is_active": true,
          "category": {
            "id": 1,
            "name": "روايات"
          }
        },
        "borrow_price": 45.0,
        "status": 1,
        "status_name": "Reserved",
        "created_at": "2026-12-21 10:30:00"
      }
    ],
    "created_at": "2026-12-21 10:30:00",
    "updated_at": "2026-12-21 10:30:00"
  }
}
```

**ملاحظة:** يعيد تفاصيل طلب واحد للمستخدم الحالي. الأخطاء: 422 للتحقق، 404 إذا لم يوجد الطلب، و403 (`Order does not belong to this user`) إذا كان الطلب لمستخدم آخر.

---

### POST `/order/add` — يحتاج توكن

**المدخلات:**
- `items` (مطلوب): مصفوفة غير فارغة، وكل عنصر يحتوي:
  - `book_id` (اختياري*): رقم الكتاب — الخادم يختار نسخاً متاحة تلقائياً.
  - `book_copy_id` (اختياري*): رقم نسخة محددة — يجب أن تكون متاحة، و`quantity` عندها يجب أن يكون `1`.
  - `quantity` (اختياري): عدد النسخ (افتراضي `1`، ويجب أن يكون 1 أو أكثر).
  - *يجب إرسال `book_id` أو `book_copy_id` على الأقل في كل عنصر.
- `due_date` (اختياري): تاريخ الاستحقاق (أي صيغة تاريخ صالحة) — الافتراضي `reserved_at + 14 يوم`، ولا يجوز أن يكون قبل تاريخ `reserved_at`.
- `reserved_at` (اختياري): تاريخ الحجز — الافتراضي الوقت الحالي.
- `is_paid` (اختياري): boolean — الافتراضي `false` ⚠️ انظر التنبيه بالأسفل.

**مثال 1 — باستخدام `book_id` + `quantity`:**

```json
{
  "due_date": "2026-12-30",
  "items": [
    { "book_id": 1, "quantity": 2 }
  ]
}
```

**مثال 2 — باستخدام `book_copy_id`:**

```json
{
  "due_date": "2026-12-30",
  "items": [
    { "book_copy_id": 1 }
  ]
}
```

**الخرج (201):**

```json
{
  "success": true,
  "message": "Order created successfully",
  "order": {
    "order_id": 1,
    "user_id": 1,
    "status": 1,
    "status_name": "Preparing",
    "due_date": "2026-12-30 00:00:00",
    "is_paid": false,
    "reserved_at": "2026-12-21 10:30:00",
    "picked_up_at": null,
    "items": [
      {
        "item_id": 1,
        "order_id": 1,
        "book_copy_id": 1,
        "book_id": 1,
        "accession_number": "10001",
        "book": {
          "book_id": 1,
          "author_id": 1,
          "category_id": 1,
          "name": "أولاد حارتنا",
          "description": "رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.",
          "price": 45.0,
          "is_active": true,
          "category": {
            "id": 1,
            "name": "روايات"
          }
        },
        "borrow_price": 45.0,
        "status": 1,
        "status_name": "Reserved",
        "created_at": "2026-12-21 10:30:00"
      }
    ],
    "created_at": "2026-12-21 10:30:00",
    "updated_at": "2026-12-21 10:30:00"
  }
}
```

**ملاحظة:** ينشئ الطلب بحالة `Preparing` (1) وعناصره بحالة `Reserved` (1). الأخطاء: 422 للتحقق (مثل عنصر بدون `book_id`/`book_copy_id` أو `quantity` أكبر من 1 مع `book_copy_id` أو كتاب غير فعال)، 404 إذا لم يوجد الكتاب/النسخة، و409 إذا لم تتوفر نسخ كافية أو كانت النسخة محجوزة.

> ⚠️ **تنبيه بخصوص `is_paid`:** الخادم يقبل الحقل ويخزنه كما أرسلته دون أي تحقق من الدفع. لا ترسل `is_paid: true` من تطبيق Flutter؛ اتركه فارغاً (يصبح `false`) أو أرسل `false`.

---

### POST `/order/update` — يحتاج توكن

**المدخلات:**
- `order_id` (مطلوب): رقم الطلب (`integer` أكبر من 0).
- `items` (اختياري): مصفوفة غير فارغة تُضاف عناصرها **إلى** عناصر الطلب الحالية (لا تستبدلها)، وكل عنصر بنفس قواعد `order/add` (`book_id` أو `book_copy_id`، و`quantity`).
- `due_date` (اختياري): تاريخ استحقاق جديد، ولا يجوز أن يكون قبل تاريخ `reserved_at` للطلب.
- `is_paid` (اختياري): boolean ⚠️ نفس تنبيه `order/add`.
- يجب إرسال `items` أو `due_date` أو `is_paid` على الأقل، وإلا يعيد 422 (`No changes provided`).

```json
{
  "order_id": 1,
  "items": [
    { "book_copy_id": 2 }
  ]
}
```

**الخرج (200):**

```json
{
  "success": true,
  "message": "Order updated successfully",
  "order": {
    "order_id": 1,
    "user_id": 1,
    "status": 1,
    "status_name": "Preparing",
    "due_date": "2026-12-30 00:00:00",
    "is_paid": false,
    "reserved_at": "2026-12-21 10:30:00",
    "picked_up_at": null,
    "items": [
      {
        "item_id": 1,
        "order_id": 1,
        "book_copy_id": 1,
        "book_id": 1,
        "accession_number": "10001",
        "book": {
          "book_id": 1,
          "author_id": 1,
          "category_id": 1,
          "name": "أولاد حارتنا",
          "description": "رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.",
          "price": 45.0,
          "is_active": true,
          "category": {
            "id": 1,
            "name": "روايات"
          }
        },
        "borrow_price": 45.0,
        "status": 1,
        "status_name": "Reserved",
        "created_at": "2026-12-21 10:30:00"
      },
      {
        "item_id": 2,
        "order_id": 1,
        "book_copy_id": 2,
        "book_id": 1,
        "accession_number": "10002",
        "book": {
          "book_id": 1,
          "author_id": 1,
          "category_id": 1,
          "name": "أولاد حارتنا",
          "description": "رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.",
          "price": 45.0,
          "is_active": true,
          "category": {
            "id": 1,
            "name": "روايات"
          }
        },
        "borrow_price": 45.0,
        "status": 1,
        "status_name": "Reserved",
        "created_at": "2026-12-21 10:35:00"
      }
    ],
    "created_at": "2026-12-21 10:30:00",
    "updated_at": "2026-12-21 10:35:00"
  }
}
```

**ملاحظة:** يعدّل طلباً للمستخدم الحالي ويعيد الطلب كاملاً بعد التعديل. الأخطاء: 422 للتحقق، 404 إذا لم يوجد الطلب، 403 إذا لم يكن للمستخدم، و400 إذا كان الطلب ملغياً (`Order is already cancelled`) أو مكتملاً (`Order is already completed`).

---

### POST `/order/items/add` — يحتاج توكن

**ملاحظة:** هذا الـ endpoint **alias** لنفس دالة `/order/update` (نفس المدخلات ونفس الخرج تماماً).

**المدخلات:**
- `order_id` (مطلوب): رقم الطلب.
- `items` (اختياري): عناصر تُضاف للطلب بنفس قواعد `order/add`.
- `due_date` (اختياري) و`is_paid` (اختياري، ⚠️ نفس التنبيه).

```json
{
  "order_id": 1,
  "items": [
    { "book_copy_id": 2 }
  ]
}
```

**الخرج (200):**

```json
{
  "success": true,
  "message": "Order updated successfully",
  "order": {
    "order_id": 1,
    "user_id": 1,
    "status": 1,
    "status_name": "Preparing",
    "due_date": "2026-12-30 00:00:00",
    "is_paid": false,
    "reserved_at": "2026-12-21 10:30:00",
    "picked_up_at": null,
    "items": [
      {
        "item_id": 1,
        "order_id": 1,
        "book_copy_id": 1,
        "book_id": 1,
        "accession_number": "10001",
        "book": {
          "book_id": 1,
          "author_id": 1,
          "category_id": 1,
          "name": "أولاد حارتنا",
          "description": "رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.",
          "price": 45.0,
          "is_active": true,
          "category": {
            "id": 1,
            "name": "روايات"
          }
        },
        "borrow_price": 45.0,
        "status": 1,
        "status_name": "Reserved",
        "created_at": "2026-12-21 10:30:00"
      },
      {
        "item_id": 2,
        "order_id": 1,
        "book_copy_id": 2,
        "book_id": 1,
        "accession_number": "10002",
        "book": {
          "book_id": 1,
          "author_id": 1,
          "category_id": 1,
          "name": "أولاد حارتنا",
          "description": "رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.",
          "price": 45.0,
          "is_active": true,
          "category": {
            "id": 1,
            "name": "روايات"
          }
        },
        "borrow_price": 45.0,
        "status": 1,
        "status_name": "Reserved",
        "created_at": "2026-12-21 10:35:00"
      }
    ],
    "created_at": "2026-12-21 10:30:00",
    "updated_at": "2026-12-21 10:35:00"
  }
}
```

**ملاحظة:** استخدمه فقط كبديل عن `/order/update` عند إضافة عناصر لطلب موجود. نفس أخطاء `/order/update`: 422، 404، 403، و400 للطلب الملغى أو المكتمل.

---

### POST `/order/cancel` — يحتاج توكن

**المدخلات:**
- `order_id` (مطلوب): رقم الطلب.
- `order_item_ids` (اختياري): مصفوفة أرقام `item_id` (من `items[].item_id`) لإلغاء عناصر محددة فقط.
  - إذا أُرسلت المصفوفة → إلغاء جزئي.
  - إذا لم تُرسل (أو كانت `null`) → إلغاء الطلب كاملاً.
  - لا ترسل مصفوفة فارغة `[]` للإلغاء الكامل؛ احذف المفتاح `order_item_ids` بدلاً منها.

**مثال 1 — إلغاء جزئي (باستخدام `order_item_ids` وليس `item_id`):**

```json
{
  "order_id": 1,
  "order_item_ids": [1]
}
```

**مثال 2 — إلغاء كامل (فقط `order_id`):**

```json
{
  "order_id": 1
}
```

**الخرج (200) — إلغاء جزئي مع بقاء عنصر آخر نشط:**

```json
{
  "success": true,
  "message": "Order cancellation processed successfully",
  "order": {
    "order_id": 1,
    "user_id": 1,
    "status": 1,
    "status_name": "Preparing",
    "due_date": "2026-12-30 00:00:00",
    "is_paid": false,
    "reserved_at": "2026-12-21 10:30:00",
    "picked_up_at": null,
    "items": [
      {
        "item_id": 1,
        "order_id": 1,
        "book_copy_id": 1,
        "book_id": 1,
        "accession_number": "10001",
        "book": {
          "book_id": 1,
          "author_id": 1,
          "category_id": 1,
          "name": "أولاد حارتنا",
          "description": "رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.",
          "price": 45.0,
          "is_active": true,
          "category": {
            "id": 1,
            "name": "روايات"
          }
        },
        "borrow_price": 45.0,
        "status": 2,
        "status_name": "Cancelled",
        "created_at": "2026-12-21 10:30:00"
      },
      {
        "item_id": 2,
        "order_id": 1,
        "book_copy_id": 2,
        "book_id": 1,
        "accession_number": "10002",
        "book": {
          "book_id": 1,
          "author_id": 1,
          "category_id": 1,
          "name": "أولاد حارتنا",
          "description": "رواية رمزية تتناول قصة عائلة في حارة مصرية عبر عدة أجيال.",
          "price": 45.0,
          "is_active": true,
          "category": {
            "id": 1,
            "name": "روايات"
          }
        },
        "borrow_price": 45.0,
        "status": 1,
        "status_name": "Reserved",
        "created_at": "2026-12-21 10:35:00"
      }
    ],
    "created_at": "2026-12-21 10:30:00",
    "updated_at": "2026-12-21 10:40:00"
  }
}
```

**ملاحظة:** لا يوجد حذف فعلي (no hard delete)؛ العناصر الملغاة تصبح حالتها `2` (Cancelled) وتبقى في قاعدة البيانات وتظهر في `GET /order`. عند الإلغاء الكامل تصبح حالة الطلب `4` (Cancelled) وكل عناصره `2`، وعند الإلغاء الجزئي يبقى الطلب كما هو ما لم يكن آخر عنصر نشط —عندها يُلغى الطلب تلقائياً (`status = 4`). الأخطاء: 422 للتحقق، 404 إذا لم يوجد الطلب، 403 إذا كان لمستخدم آخر، و400 إذا كان الطلب ملغياً مسبقاً (`Order is already cancelled`) أو مكتملاً (`Cannot cancel a completed order`). المعرفات غير التابعة للطلب تُتجاهل بصمت.
