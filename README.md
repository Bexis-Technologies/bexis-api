# BEXIS Backend (`bexis-api`)

BEXIS's core backend and authenticated application, built as a **Laravel 13 + PHP 8.4 modular monolith** serving three surfaces from a single deployable codebase:

1. **Authenticated Web Application** — Laravel + Inertia.js + React 19 + TypeScript (session authentication via the `web` guard).
2. **Versioned REST API (`/api/v1`)** — Sanctum bearer-token authentication for external integrations and future mobile clients.
3. **Internal Administration (`/admin`)** — Filament v3 admin panel gated on the `super_admin` role.

The public marketing website lives separately in `bexis-web` (Next.js) and links authenticated flows here.

---

## Requirements

- **PHP `^8.4`** (with `pdo_sqlite`, `pdo_pgsql`, `intl`, `mbstring`, `gd`, `zip`, `bcmath`, `exif`)
  > On Windows machines where XAMPP PHP 8.2 is on `PATH`, run PHP/Composer through Laravel Herd's PHP 8.4 binary (e.g. `%USERPROFILE%\.config\herd\bin\php84\php.exe`).
- **Composer 2.x**
- **Node.js 22+ & npm** (for Vite 8, React 19, TypeScript, Tailwind CSS v4)

---

## Local Setup

```bash
# 1. Install backend and frontend dependencies
composer install
npm install

# 2. Configure environment
cp .env.example .env
php artisan key:generate

# 3. Create local SQLite database (default in .env.example) and run migrations + seeders
touch database/database.sqlite
php artisan migrate --seed
php artisan storage:link

# 4. Build frontend assets (or run Vite in dev mode)
npm run build
```

### Seeding an Initial Super Admin

`DatabaseSeeder` runs `RoleSeeder` followed by `AdminSeeder`. There are no hardcoded credentials. To provision a local Super Admin for `/admin` and `/dashboard`, set these keys in `.env` before running `php artisan db:seed`:

```dotenv
ADMIN_EMAIL=admin@bexis.local
ADMIN_NAME="Bexis Admin"
ADMIN_PASSWORD=choose-a-local-password
```

When `ADMIN_EMAIL` or `ADMIN_PASSWORD` is left blank, `AdminSeeder` skips cleanly with a warning.

---

## Running Locally

```bash
# Backend server (http://127.0.0.1:8000)
php artisan serve

# Vite dev server for Inertia / React hot reload
npm run dev
```

Key local URLs:
- Inertia login: `http://127.0.0.1:8000/login`
- Inertia placeholder dashboard: `http://127.0.0.1:8000/dashboard`
- Filament admin panel: `http://127.0.0.1:8000/admin`
- API health check: `http://127.0.0.1:8000/api/health`

---

## Quality Checks

Run these before opening a PR:

```bash
# PHPUnit test suite (in-memory SQLite)
php artisan test

# Laravel Pint code style check
./vendor/bin/pint --test

# TypeScript type-checking
npm run typecheck

# Production frontend build (runs tsc --noEmit && vite build)
npm run build
```

---

## Documentation

- [Architecture Overview](docs/architecture.md) — module boundaries, runtime surfaces, tenancy, and contracts
- [Coding Standards](docs/coding-standards.md) — PHP, Laravel, Inertia, React, TypeScript, and testing conventions
- [Developer Handoff Guide](docs/developer-handoff.md) — module ownership, adding features, coordination boundaries, and 3-developer work split
- [Registration API Contract](docs/register-api-docs.md) — frozen `/api/v1/register` contract
- [Tech Debt Register](docs/docs.tech-debt.md) — tracked follow-ups
