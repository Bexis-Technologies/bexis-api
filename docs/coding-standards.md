# Bexis API — Coding Standards

Practical conventions for writing consistent, maintainable backend code.

---

## PHP & General

- **PHP 8.3+.** Use modern PHP features: enums, readonly properties, union types, named arguments, match expressions, fibers where appropriate.
- **`declare(strict_types=1)` in every file.** Place it immediately after the opening `<?php` tag.
- **No unnecessary `else` after a `return`.** Use early-return / guard-clause style.
- **Avoid magic strings and numbers.** Use named constants, enums, or config values.
- **Prefer `final` classes** for Actions, DTOs, Exceptions, and other leaf classes that should not be extended.
- **Prefer `readonly` for DTO properties** — DTOs are value objects and should be immutable.
- **Follow PSR-12** for code style. Formatting is enforced by Pint (`vendor/bin/pint`).

---

## Naming Conventions

| Thing | Convention | Example |
|---|---|---|
| Classes | PascalCase | `CreateConversationAction` |
| Methods | camelCase | `execute()`, `getUserMessage()` |
| Variables | camelCase | `$conversationData`, `$userId` |
| Constants / Enum cases | UPPER_SNAKE or PascalCase for backed enums | `MAX_RETRIES`, `Status::Active` |
| Database tables | snake_case, plural | `conversations`, `user_profiles` |
| Database columns | snake_case | `created_at`, `user_id` |
| Files | Match class name exactly | `CreateConversationAction.php` |
| Routes | kebab-case, plural resource names | `/api/conversations`, `/api/knowledge-bases` |
| Route names | dot-notation, domain-prefixed | `conversations.index`, `conversations.store` |

---

## Controllers

- **Thin controllers only.** A controller method must: (1) validate via Form Request, (2) delegate to an Action, (3) return a response using `ApiResponse`.
- **One public method per controller** (single-action controllers) unless the controller is a simple CRUD resource controller.
- **Use constructor injection** for Action dependencies.
- **Never write SQL, Eloquent queries, or business logic in controllers.**

```php
// Good
final class StoreConversationController extends Controller
{
    public function __construct(
        private readonly CreateConversationAction $action,
    ) {}

    public function __invoke(StoreConversationRequest $request): JsonResponse
    {
        $conversation = $this->action->execute($request->toDto());

        return ApiResponse::success(
            new ConversationResource($conversation),
            'Conversation created.',
            Response::HTTP_CREATED,
        );
    }
}
```

---

## Actions (Use Cases)

- **One action per use case.** An action does exactly one thing: `CreateConversationAction`, `ArchiveConversationAction`.
- **Actions are `final` classes** with a single public `execute()` method.
- **Actions receive a DTO or individual primitives** and return a domain object or void.
- **Actions own the transaction boundary.** Wrap multi-step DB operations in `DB::transaction()`.
- **Actions dispatch events** after successfully completing their work.

```php
final class CreateConversationAction
{
    public function __construct(
        private readonly ConversationRepositoryInterface $repository,
    ) {}

    public function execute(ConversationData $data): Conversation
    {
        return DB::transaction(function () use ($data): Conversation {
            $conversation = $this->repository->create($data);

            event(new ConversationCreated($conversation));

            return $conversation;
        });
    }
}
```

---

## Models

- **Models live in `app/Domain/<Domain>/Models/`.**
- **Thin models.** Models contain: `$fillable`/`$guarded`, casts, relationships, and local query scopes. Nothing else.
- **No business logic in models.** Business logic belongs in Actions.
- **Use `$casts`** for boolean, date, enum, and JSON columns.
- **Define all relationships explicitly** — do not rely on magic.

---

## Repositories and DTOs

### Repositories

- **Define a repository interface in `app/Domain/<Domain>/Repositories/`.**
- **Provide an Eloquent implementation in `app/Infrastructure/Persistence/`.**
- **Bind the interface to the implementation** in a service provider.
- Keep repository methods focused: `findById`, `findByEmail`, `create`, `update`, `delete`, `paginate`.

```php
// Interface (Domain layer)
interface ConversationRepositoryInterface
{
    public function findById(int $id): Conversation;
    public function create(ConversationData $data): Conversation;
    public function paginate(int $perPage = 15): LengthAwarePaginator;
}

// Implementation (Infrastructure layer)
final class EloquentConversationRepository implements ConversationRepositoryInterface
{
    public function findById(int $id): Conversation
    {
        return Conversation::findOrFail($id);
    }
    // ...
}
```

### DTOs

- **DTOs are `final readonly` classes** that carry typed data between layers.
- **DTOs should be constructable from a Form Request** via a `toDto()` method on the request.
- **DTOs must not contain business logic** — only data.

```php
final readonly class ConversationData
{
    public function __construct(
        public readonly string $title,
        public readonly int $userId,
        public readonly ?string $description = null,
    ) {}
}
```

---

## Request Validation

- **Use Form Request classes** for all validation and authorization logic.
- Form Requests live in `app/Http/Requests/`.
- **`authorize()` must always be implemented** — do not simply `return true` without thought.
- **Add a `toDto()` method** to map validated input to a DTO.
- Use clear, descriptive validation messages.

```php
final class StoreConversationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null; // Replace with real policy checks
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function toDto(): ConversationData
    {
        return new ConversationData(
            title: $this->string('title'),
            userId: $this->user()->id,
            description: $this->string('description') ?: null,
        );
    }
}
```

---

## API Resources and Responses

- **Always use API Resource classes** to shape JSON output. Never return raw Eloquent models or arrays.
- API Resources live in `app/Http/Resources/`.
- **All responses go through `ApiResponse`** (`app/Shared/Http/ApiResponse.php`).
- Use collections (`ResourceName::collection($items)`) for list responses.
- The response envelope is: `{ success, data, message, errors }`.

```php
final class ConversationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
```

---

## Error Handling

- **Use typed exceptions** that extend `App\Shared\Exceptions\AppException`.
- Define domain-specific exceptions in `app/Domain/<Domain>/Exceptions/` or in `app/Shared/Exceptions/` if cross-domain.
- Exception rendering is handled in `bootstrap/app.php` — no try/catch in controllers for expected domain exceptions.
- **Never expose stack traces or internal messages** to API consumers in production (`APP_DEBUG=false`).
- Laravel validation errors (422) and auth errors (401, 403) are handled automatically by the framework.

| Exception class | HTTP status |
|---|---|
| `NotFoundException` | 404 |
| `UnauthorizedException` | 403 |
| `ValidationException` | 422 (framework-handled) |
| `AppException` (other) | 500 |

---

## Authentication and Authorization

- **Use Laravel Sanctum** for API token authentication (to be configured when auth is implemented).
- **Use Laravel Policies** for resource-level authorization. Bind policies to models and call them from Form Requests (`$this->authorize('update', $model)`) or controllers.
- **Never perform authorization checks in Actions.** Authorization belongs in the HTTP layer (Form Requests or controller) — Actions assume the caller is already authorized.
- **Route protection:** protect routes using `auth:sanctum` middleware, not ad-hoc checks inside controllers.

---

## Database Conventions

- **One migration file per change.** Never modify existing migrations after they have been shared.
- **Table names:** snake_case, plural (e.g. `conversations`, `knowledge_bases`).
- **Column names:** snake_case (e.g. `created_at`, `deleted_at`, `user_id`).
- **Foreign keys:** `{singular_table_name}_id` (e.g. `conversation_id`, `user_id`).
- **Always define `up()` and `down()`** in migrations.
- **Use soft deletes (`SoftDeletes`)** for entities that should be recoverable.
- **Use UUIDs or ULIDs** for primary keys on publicly-referenced resources (to avoid enumeration attacks). Use auto-increment integers for internal join tables.
- **Index foreign keys and commonly-queried columns.**
- Avoid raw SQL unless there is a genuine performance reason; use Eloquent query builder instead.

---

## Queues, Jobs and Events

- **Jobs live in `app/Infrastructure/Queue/`.** Jobs are dispatched by Actions after state has been committed to the database.
- **Events live in `app/Domain/<Domain>/Events/`.** Events are dispatched by Actions using `event()`.
- **Listeners live in `app/Infrastructure/` or alongside the relevant domain**, and are registered in `EventServiceProvider`.
- **Jobs must be idempotent** — they must be safe to retry.
- **Always define `$tries`, `$timeout`, and `$backoff`** on non-trivial jobs.
- Use queues for: sending emails, processing uploads, calling external APIs, and anything that should not block the HTTP response.

---

## Notifications

- **Notification classes live in `app/Infrastructure/Notifications/`.**
- Use Laravel's `Notifiable` trait on models that can receive notifications.
- Support multiple channels (mail, database, broadcast) within a single Notification class.
- **Database notifications** are preferred for in-app notifications (requires `notifications` table migration).

---

## Testing Conventions

- **Feature tests** test the full HTTP layer: request → controller → action → response. They live in `tests/Feature/`.
- **Unit tests** test individual classes (Actions, DTOs, helpers) in isolation. They live in `tests/Unit/`.
- **Use an in-memory SQLite database** for tests (`DB_DATABASE=:memory:`).
- **Use factories** (`database/factories/`) to create test data. Do not hardcode data in tests.
- **Use `RefreshDatabase`** trait in Feature tests that interact with the database.
- **Test all HTTP status codes and response shapes**, not just the happy path. Always test 401, 403, 404, and 422 responses.
- **Aim for high Action/use-case coverage** in Unit tests.
- Name tests descriptively: `test_it_creates_a_conversation_for_authenticated_user()`.

```bash
# Run all tests
php artisan test

# Run with coverage
php artisan test --coverage

# Run a specific suite
php artisan test --testsuite=Feature
```

---

## Formatting and Static Analysis

### Laravel Pint

Laravel Pint (PSR-12 / Laravel preset) is included by default.

```bash
# Fix all files
./vendor/bin/pint

# Check without fixing (CI)
./vendor/bin/pint --test
```

### Artisan

```bash
# Clear compiled files
php artisan optimize:clear

# List all routes
php artisan route:list
```

### Recommended pre-commit workflow

```bash
./vendor/bin/pint --test && php artisan test
```
