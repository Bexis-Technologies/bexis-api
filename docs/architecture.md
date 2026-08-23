# Bexis API — Architecture

This document describes the backend architecture for the Bexis API, a **Laravel 11 modular monolith**.

---

## Stack

| Concern | Technology |
|---|---|
| Language | PHP 8.3 |
| Framework | Laravel 11 |
| API style | RESTful JSON API |
| Database | MySQL (production) / SQLite (testing) |
| Queue | Laravel Queues (Redis in production) |
| Auth | Laravel Sanctum (planned) |

---

## High-Level Structure

The project uses a **modular monolith** pattern: a single deployable Laravel application whose internal code is organized into clearly separated domain modules rather than procedural feature files.

```
bexis-api/
├── app/
│   ├── Domain/             # Business/domain logic, organized by feature domain
│   ├── Infrastructure/     # External-system integrations (DB, queues, mail, etc.)
│   ├── Shared/             # Cross-domain utilities, base classes, HTTP helpers
│   └── Http/               # Laravel HTTP layer (Controllers, Middleware, Requests, Resources)
├── bootstrap/
├── config/
├── database/
│   ├── migrations/
│   ├── factories/
│   └── seeders/
├── docs/
├── routes/
│   ├── api.php
│   └── console.php
└── tests/
    ├── Feature/
    └── Unit/
```

---

## Folder Responsibilities

### `app/Domain/`

Contains **business/domain logic** organized by feature domain. Each domain is a self-contained module.

A domain directory follows this structure:

```
app/Domain/<DomainName>/
├── Actions/            # Single-purpose action classes (the application use-case layer)
├── DTOs/               # Data Transfer Objects: typed, immutable value carriers
├── Models/             # Eloquent models scoped to this domain
├── Repositories/       # Repository interfaces (contracts)
└── Events/             # Domain events dispatched by actions
```

**Rules:**
- Business logic lives in `Actions/`, not in controllers or models.
- Models should be thin (scopes, relationships, casts only). No business logic in models.
- Repositories abstract the data layer. The interface lives in `Domain/`; the implementation lives in `Infrastructure/Persistence/`.
- Domains do not depend on each other's internals. Cross-domain communication is via events or shared DTOs.

**Example domain:**

```
app/Domain/Conversation/
├── Actions/
│   └── CreateConversationAction.php
├── DTOs/
│   └── ConversationData.php
├── Models/
│   └── Conversation.php
├── Repositories/
│   └── ConversationRepositoryInterface.php
└── Events/
    └── ConversationCreated.php
```

---

### `app/Infrastructure/`

Contains **implementations that integrate with external systems**.

```
app/Infrastructure/
├── Persistence/        # Eloquent repository implementations (implements Domain interfaces)
├── Notifications/      # Laravel Notification classes
└── Queue/              # Job classes dispatched to the queue
```

**Rules:**
- Repository implementations live here, not in `Domain/`.
- Jobs, notifications, and external service clients (e.g. S3, SendGrid wrappers) live here.
- Infrastructure classes depend on Domain interfaces — never the reverse.

---

### `app/Shared/`

Contains **genuinely cross-domain code** that is not specific to any one domain.

```
app/Shared/
├── Exceptions/         # Base exception classes (AppException, NotFoundException, etc.)
└── Http/
    ├── ApiResponse.php         # Centralised JSON response factory
    └── Middleware/             # Shared HTTP middleware (ForceJsonResponse, SetLocale, etc.)
```

**Rules:**
- Only place code here when it is used by two or more domains.
- Do not put domain logic here.

---

### `app/Http/` (Laravel HTTP Layer)

Contains the **HTTP presentation layer** — controllers, form requests, and API resources.

```
app/Http/
├── Controllers/        # Thin controllers: validate → delegate to Action → return response
├── Middleware/         # HTTP middleware registered in bootstrap/app.php
├── Requests/           # Form Request classes (validation + authorization)
└── Resources/          # API Resource classes (response shaping)
```

**Rules:**
- Controllers must be thin. They: accept a request, delegate to an Action, and return an API response. No business logic.
- Each controller action calls at most one Action class.
- Form Requests handle both validation (`rules()`) and authorization (`authorize()`).
- API Resources shape the JSON output. Raw Eloquent models are never returned directly.

---

### `routes/`

- `api.php` — all API routes. Organized by domain; each domain's routes should be extracted to a separate file and `require_once`'d from `api.php` as the project grows.
- `console.php` — scheduled commands.
- No `web.php` — this is an API-only project.

---

### `database/`

- `migrations/` — database migrations. One migration per schema change.
- `factories/` — Eloquent model factories (used in tests and seeders).
- `seeders/` — database seeders (dev/testing data only; never run in production without review).

---

### `tests/`

```
tests/
├── Feature/    # Full HTTP-layer tests using Laravel's HTTP test helpers
└── Unit/       # Pure unit tests for Actions, DTOs, and domain logic
```

---

## Key Principles

1. **Controllers are thin.** All business logic lives in Action classes.
2. **Domains are self-contained.** A domain module owns its models, actions, DTOs, and repository contracts.
3. **Infrastructure implements, Domain declares.** Domain defines repository interfaces; Infrastructure provides Eloquent implementations.
4. **One action per use case.** Each Action class does exactly one thing.
5. **Consistent API responses.** All responses go through `ApiResponse::success()` or `ApiResponse::error()`.
6. **No raw model output.** Always use an API Resource to shape JSON responses.
7. **Tests for everything meaningful.** Feature tests cover HTTP behavior; Unit tests cover Action and domain logic.
