# BEXIS Backend — Architecture

This document describes the architecture of `bexis-api`, a **Laravel 13 + PHP 8.4 modular monolith** that serves the authenticated BEXIS application via Inertia.js + React + TypeScript, the versioned `/api/v1` REST API, and Filament internal administration.

> The public marketing site (`bexis-web`) is a standalone Next.js repository with no authentication or product logic.

---

## Stack

| Concern | Technology |
|---|---|
| Language | PHP `^8.4` (`declare(strict_types=1)` everywhere) |
| Backend Framework | Laravel 13 |
| Authenticated Web UI | Inertia.js (`inertiajs/inertia-laravel ^3.8`, `@inertiajs/react ^3.11`), React 19, TypeScript 5.9, Tailwind CSS v4, Vite 8 |
| REST API Auth | Laravel Sanctum `^4.3` (bearer tokens) |
| Web App Auth | Laravel session auth (`web` guard; database-backed sessions in local & Render production) |
| Roles & Permissions | Spatie Laravel Permission `^8.3` |
| Internal Admin | Filament `^3.2` (`/admin`) |
| Database | PostgreSQL (production on Render) / SQLite (local dev & in-memory testing) |
| Code Style | Laravel Pint |

---

## Three Runtime Surfaces

| Surface | Route Entry | Auth Mechanism | Middleware Notes |
|---|---|---|---|
| **Authenticated App (Inertia)** | `routes/web.php` (`/login`, `/logout`, `/dashboard`, future app pages) | Laravel `web` session guard | `HandleInertiaRequests` is applied **only** to the Inertia route group — never globally. |
| **Versioned REST API** | `routes/api.php` (`/api/health`, `/api/v1/*`) | Sanctum bearer tokens (`auth:sanctum`) | `ForceJsonResponse` prepended to `api` middleware. `statefulApi()` is intentionally **not** enabled. |
| **Internal Admin (Filament)** | `/admin/*` + module web route `/admin/waitlist/export` | `web` session + `SuperAdmin` role (`User::canAccessPanel()` & `access-admin-panel` gate) | Completely isolated from Inertia middleware. Filament discovers module resources (e.g. `Modules/Waitlist/Filament/Resources`). |

---

## Directory Structure

```text
bexis-api/
├── app/
│   ├── Http/Controllers/
│   │   ├── Controller.php                  # Shared base controller
│   │   └── DashboardController.php         # Placeholder Inertia dashboard shell
│   ├── Modules/
│   │   ├── Company/                        # Company lifecycle, registration, tenancy trait, CompanyPolicy
│   │   ├── Identity/                       # Users, verification tokens, password reset, roles/permissions, session auth
│   │   ├── Notifications/                  # Recipient & NotificationSender contracts, Mailables, Listeners
│   │   └── Waitlist/                       # Independent public waitlist signup, admin CSV export, Filament resource
│   ├── Providers/
│   │   ├── AppServiceProvider.php          # App-wide bindings only (currently empty)
│   │   └── Filament/AdminPanelProvider.php # Filament panel config & module resource discovery
│   └── Shared/
│       ├── Contracts/EntitlementsContract.php   # Billing entitlements seam (no billing logic yet)
│       ├── Entitlements/NullEntitlements.php    # Permissive default until Billing module ships
│       ├── Exceptions/                          # AppException hierarchy rendered to JSON in bootstrap/app.php
│       ├── Http/
│       │   ├── ApiResponse.php                  # Consistent JSON response envelope
│       │   └── Middleware/                      # ForceJsonResponse, HandleInertiaRequests, SetLocale
│       └── Providers/SharedServiceProvider.php  # Cross-cutting bindings
├── bootstrap/
│   ├── app.php                             # Routing, API middleware, AppException -> HTTP status map
│   └── providers.php                       # Explicit module & shared service provider registry
├── config/
│   └── admin.php                           # Env-driven initial Super Admin config (no hardcoded secrets)
├── database/
│   ├── factories/                          # CompanyFactory, UserFactory
│   ├── migrations/                         # Additive schema & data migrations (never rewrite shared history)
│   └── seeders/                            # DatabaseSeeder, RoleSeeder, AdminSeeder
├── resources/
│   ├── css/app.css                         # Tailwind CSS v4 entry
│   ├── js/
│   │   ├── app.tsx                         # Inertia + React 19 entry point (eager page glob)
│   │   ├── Components/                     # Reusable UI primitives (InputError, PrimaryButton)
│   │   ├── Layouts/                        # AppLayout (authenticated shell), GuestLayout
│   │   ├── Pages/                          # Inertia pages (Auth/Login.tsx, Dashboard.tsx)
│   │   └── types/                          # Shared TypeScript props (SharedProps, User, CompanySummary)
│   └── views/
│       ├── app.blade.php                   # Inertia root Blade template
│       └── emails/                         # Markdown email templates
├── routes/
│   ├── api.php                             # Loads module v1 API routes via `require` (not `require_once`)
│   ├── console.php
│   └── web.php                             # Health, root redirect, module web routes, Inertia group
└── tests/
    ├── Feature/                            # HTTP, Inertia, Filament, policy, and migration tests
    └── Unit/                               # Pure unit tests (contracts, value logic)
```

---

## Module Anatomy & Boundaries

Only modules with real, active functionality exist today: **`Identity`**, **`Company`**, **`Waitlist`**, and **`Notifications`**. Do not create empty placeholder directories for unbuilt domains.

Each module is self-contained under `app/Modules/<ModuleName>/` and uses only the subdirectories it actually needs:

```text
app/Modules/<ModuleName>/
├── Actions/            # Single-purpose use cases (own business logic & DB transactions)
├── Concerns/           # Module-owned traits (e.g. Company\Concerns\BelongsToCompany)
├── Contracts/          # Public interfaces exposed to other modules
├── Data/               # Immutable readonly DTOs
├── Enums/              # Backed enums (implement Filament HasLabel/HasColor when used in Filament)
├── Events/             # Domain events dispatched after transaction commit
├── Filament/           # Module-owned Filament Resources & Pages
├── Http/
│   ├── Controllers/    # Thin API and/or Inertia adapters over shared Actions
│   ├── Requests/       # Form Requests (validation, authorisation, toDto())
│   └── Resources/      # API JSON Resources
├── Listeners/          # Event listeners (explicitly wired in the module's ServiceProvider)
├── Mail/               # Mailables
├── Models/             # Eloquent models
├── Policies/           # Model authorisation policies (explicitly registered via Gate::policy)
├── Providers/          # Module ServiceProvider (registered in bootstrap/providers.php)
├── Repositories/       # Repository interfaces co-located with Eloquent implementations
└── Routes/             # api.php (mounted under /api/v1) and/or web.php
```

### Agreed Domain Boundaries

- **Company naming stays `Company`** (do not rename to `Organisation`).
- **Waitlist stays independent** — no dependency on `Identity` or `Company`.
- **Notifications is recipient-agnostic** — `NotificationSender::send(Recipient $recipient, Mailable $mailable)` works for both `User` and `WaitlistEntry` (and future invitees/candidates without user accounts).
- **Assessments and Behavioural Intelligence are separate future domains:**
  - `Assessments` owns instruments, question banks, test sessions, and raw scoring.
  - `BehaviouralIntelligence` owns derived behavioural profiles, signals, and insights built on top of assessment outputs.
- **Billing entitlements seam exists ahead of Billing:**
  - `App\Shared\Contracts\EntitlementsContract` is bound to `NullEntitlements` (permissive default) in `SharedServiceProvider`.
  - Future modules (e.g. `Jobs`, `Recruitment`, `Assessments`) should inject `EntitlementsContract` for feature/quota checks so a future `Billing` module can swap the binding without rewriting callers.
- **`Shared` must never depend on a module.** Cross-module contracts in `app/Shared` take primitives (e.g. `int $companyId`), not module Eloquent models.

### Cross-Module Communication Rules

1. **Avoid duplicating business logic between API and Inertia:** both an API controller and an Inertia controller call the same `Action` class.
2. **Cross-module side effects use domain events** (e.g. `CompanyRegistered` → `Notifications\Listeners\SendEmailVerificationCode`, wired explicitly in `NotificationsServiceProvider`).
3. **Policies and event listeners are registered explicitly** in each module's ServiceProvider, because Laravel's default auto-discovery only scans `app/Policies` and `app/Listeners`.
4. **Route files are loaded with `require`, never `require_once`:** PHPUnit rebuilds the application between tests and re-executes `routes/api.php` / `routes/web.php`.

---

## Tenancy & Authorisation Model

- **Column-based tenancy (`company_id`), not global scopes:**
  - Tenant-owned models use `App\Modules\Company\Concerns\BelongsToCompany` and filter explicitly with `->forCompany($companyOrId)`.
  - Global scopes are intentionally avoided so Super Admins and Filament admin queries are never silently filtered.
- **Authorisation boundaries:**
  - `CompanyPolicy` (`view`, `update`) enforces that users can only access their own company (`$user->company_id === $company->getKey()`), and only `CompanyOwner` / `Administrator` may update company records.
  - `IdentityServiceProvider` registers `Gate::define('access-admin-panel', ...)` (checks `$user->isSuperAdmin()`) and `Gate::before(...)` so `SuperAdmin` bypasses tenant policies.
  - Authorisation belongs in middleware, Form Requests, policies, or controllers — **never inside Actions**.

---

## Preserved Public API Contract (`/api/v1`)

| Method | URI | Route Name | Middleware | Auth |
|---|---|---|---|---|
| `GET` | `/api/health` | — | `api` | Public |
| `POST` | `/api/v1/register` | `register` | `throttle:5,1` | Public (issues Sanctum bearer token) |
| `POST` | `/api/v1/password/forgot` | `password.forgot` | `throttle:3,1` | Public |
| `POST` | `/api/v1/password/reset` | `password.reset` | `throttle:6,1` | Public |
| `POST` | `/api/v1/email/verify` | `email.verify` | `auth:sanctum`, `throttle:6,1` | Bearer (+ 5-attempt cap per token -> `429`) |
| `POST` | `/api/v1/email/resend` | `email.resend` | `auth:sanctum`, `throttle:1,1` | Bearer |
| `POST` | `/api/v1/waitlist` | `waitlist.join` | `throttle:5,1` | Public |

All API responses use `App\Shared\Http\ApiResponse` (`{ success, message, data }` / `{ success, message, errors? }`).

---

## Operational Notes & Known Constraints

- **Synchronous mail until a queue worker is deployed:** `Dockerfile` and `render.yaml` do not run a queue worker yet. `MailNotificationSender` sends synchronously, and `SendEmailVerificationCode` catches/logs transport failures so registration does not return HTTP 500 after committing the account. Do not introduce queue-dependent features until a worker process is provisioned.
- **Database-backed sessions:** Both `.env.example` and `render.yaml` use `SESSION_DRIVER=database` backed by the `sessions` table in `0001_01_01_000000_create_users_table.php`.
- **Morph-type compatibility:** `2026_12_13_000001_update_user_morph_types_after_namespace_move.php` safely rewrites existing `App\Domain\Identity\Models\User` rows in `model_has_roles`, `model_has_permissions`, and `personal_access_tokens` to `App\Modules\Identity\Models\User`.
- **Production HTTPS:** `AdminPanelProvider` only forces `https` when `app()->isProduction()` is true, keeping local HTTP development working.
