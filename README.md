# Edu library

Monorepo containing the Laravel REST API (`backend/`) and Flutter application (`frontend/`).

## Structure

```text
├── backend/     # Laravel API
└── frontend/    # Flutter App (3.x)
```

## Requirements

- PHP >= 8.2 & Composer
- Flutter SDK >= 3.1.0

## Setup & Installation

### 1. Backend (Laravel)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

### 2. Frontend (Flutter)

```bash
cd frontend
flutter pub get
```

## Running & Testing

Run both services simultaneously in separate terminals.

**Terminal 1 — Start API Server:**

```bash
cd backend
php artisan serve --host=0.0.0.0 --port=8000
```

**Terminal 2 — Run Flutter App:**

```bash
cd frontend
flutter run
```

**Verify Connection:**
Tap the floating refresh button in the Flutter app to fetch `/api/hello` from the local Laravel server.

## API Base URL Reference

| Target Environment                | Base URL                          |
| :-------------------------------- | :-------------------------------- |
| Desktop (Linux / Windows / macOS) | `http://127.0.0`                  |
| Android Emulator                  | `http://10.0.2`                   |
| Physical Device (Local Network)   | `http://<HOST_LOCAL_IP>:8000/api` |
