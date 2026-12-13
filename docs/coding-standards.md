# BEXIS Backend — Coding Standards

Practical conventions for writing consistent, maintainable PHP, Laravel, Inertia, React, and TypeScript code in `bexis-api`. For module layout and boundaries, see [architecture.md](architecture.md).

---

## PHP & General

- **PHP 8.4+.** Use modern PHP features: typed constants, backed enums, `readonly` properties/classes, union types, named arguments, `match` expressions.
- **`declare(strict_types=1);` in every PHP file** immediately after `<?php`.
- **Prefer `final` classes** for Actions, Data DTOs, Controllers, Form Requests, Policies, Repositories, Service Providers, and Exceptions.
- **Prefer `final readonly` for DTOs** under `app/Modules/<Module>/Data/`.
- **No unnecessary `else` after `return` or `throw`.** Use guard clauses and early returns.
- **Avoid magic strings and numbers.** Use backed enums, class constants, or config values.
- **Code style is enforced by Laravel Pint** (`./vendor/bin/pint --test`).

---

## Naming & Namespace Conventions

| Thing | Convention | Location / Example |
|---|---|---|
| Module namespace | `App\Modules\<Module>\...` | `App\Modules\Company\Actions\RegisterCompanyAction` |
| Shared namespace | `App\Shared\...` | `App\Shared\Contracts\EntitlementsContract` |
| Actions | Verb + Noun (`final`, single `execute()`) | `VerifyEmailAction`, `ExportWaitlistCsv` |
| DTOs | `final readonly class` | `app/Modules/<Module>/Data/RegisterCompanyData.php` |
| Repositories | Interface + Eloquent implementation co-located | `app/Modules/<Module>/Repositories/` |
| Controllers | Thin, single-action `__invoke()` (or small resource controller for Inertia CRUD) | `app/Modules/<Module>/Http/Controllers/` |
| Form Requests | `*Request` with `authorize()`, `rules()`, and `toDto()` | `app/Modules/<Module>/Http/Requests/` |
| API Resources | `*Resource` extending `JsonResource` | `app/Modules/<Module>/Http/Resources/` |
| Policies | `<Model>Policy`, registered in module provider | `app/Modules/<Module>/Policies/CompanyPolicy.php` |
| Database tables | `snake_case`, plural | `waitlist_entries`, `email_verification_tokens` |
| API route names | dot-notation | `register`, `waitlist.join`, `jobs.store` |
| Inertia pages | PascalCase `.tsx` matching controller component string | `resources/js/Pages/Auth/Login.tsx` -> `Inertia::render('Auth/Login')` |

---

## Controllers (API & Inertia)

- **Thin adapters only.** Never put business logic or multi-step persistence in controllers.
- **Share Actions across API and Inertia:** if both `/api/v1/...` and an Inertia route trigger the same use case, both controllers delegate to the same Action in `app/Modules/<Module>/Actions/`.
- **API controllers** return `ApiResponse::success(...)` / `ApiResponse::error(...)` and wrap models in `JsonResource` classes. Never return raw Eloquent models.
- **Inertia controllers** return `Inertia::render('Module/Page', [...])` or `RedirectResponse` with flash messages (`->with('success', ...)`). Pass only the minimal, explicitly shaped props the page needs — never dump whole Eloquent models into Inertia props.

```php
// API controller example
final class RegisterCompanyController extends Controller
{
    public function __construct(
        private readonly RegisterCompanyAction $action,
    ) {}

    public function __invoke(RegisterCompanyRequest $request): JsonResponse
    {
        $result = $this->action->execute($request->toDto());

        return ApiResponse::success(
            [
                'company' => new CompanyResource($result->company),
                'user' => new UserResource($result->owner),
                'token' => $result->token,
            ],
            'Company registered successfully.',
            Response::HTTP_CREATED,
        );
    }
}
```

---

## Actions (Use Cases)

- **One action per use case** with a single public `execute()` method.
- **Receive DTOs, models, or typed primitives — never `Illuminate\Http\Request`.**
- **Own the transaction boundary:** wrap multi-step writes in `DB::transaction()`.
- **Dispatch domain events after commit** so listeners never act on rolled-back writes.
- **Never perform HTTP authorisation inside Actions.** Assume the HTTP layer (middleware, policy, Form Request) already authorised the caller.

---

## Models & Tenancy

- **Live in `app/Modules/<Module>/Models/`.**
- **Keep mass-assignment narrow.** Use `#[Fillable([...])]` and exclude security/lifecycle fields (`company_id`, `status`, `verified_at`, `email_verified_at`, `oauth_provider_id`).
- **Explicit factory binding:** since models live under `App\Modules`, override `protected static function newFactory()` and set `protected $model = ...` on the factory.
- **Company-scoped models** must use `App\Modules\Company\Concerns\BelongsToCompany` and filter queries explicitly with `->forCompany($companyId)`. Do not attach global scopes.

---

## Repositories & DTOs

- Keep repository interfaces and Eloquent implementations together in `app/Modules/<Module>/Repositories/` and bind them in the module's `ServiceProvider::register()`.
- Keep DTOs pure immutable value carriers (`final readonly class`) under `app/Modules/<Module>/Data/`.

---

## Request Validation & Authorisation

- Use Form Requests for all non-trivial input validation.
- Implement `authorize()` intentionally (or enforce policies via route `can:` middleware / `$this->authorize(...)`).
- Register every module policy explicitly with `Gate::policy(Model::class, ModelPolicy::class)` in the module's `ServiceProvider::boot()`.
- For company-scoped resources, verify membership (`$user->company_id === $record->company_id`) in the policy; `SuperAdmin` bypasses automatically via `Gate::before` in `IdentityServiceProvider`.

---

## Error Handling

- Domain errors extend `App\Shared\Exceptions\AppException` and expose a safe `getUserMessage()`.
- Map expected exceptions to HTTP statuses in `bootstrap/app.php` (currently: `NotFoundException` -> 404, `UnauthorizedException` -> 403, `InvalidVerificationCodeException` / `EmailAlreadyVerifiedException` / `InvalidResetTokenException` -> 422, `TooManyVerificationAttemptsException` -> 429).
- Never leak internal exception details in production (`APP_DEBUG=false`).

---

## Notifications & Email

- Actions send mail through `App\Modules\Notifications\Contracts\NotificationSender`, never calling `Mail::to(...)` directly.
- Models that receive transactional email implement `App\Modules\Notifications\Contracts\Recipient` (`notificationEmail()`, `notificationName()`).
- Mail is currently **synchronous** because deployment does not yet run a queue worker. Do not switch mailables to `ShouldQueue` until a worker is configured in `Dockerfile` and `render.yaml`.

---

## Inertia, React & TypeScript (`resources/js/`)

- **TypeScript strict mode** is enabled (`tsconfig.json`); keep `npm run typecheck` passing with zero errors.
- **Keep `HandleInertiaRequests` scoped** to the Inertia route group in `routes/web.php` — never attach it globally or to Filament routes.
- **Minimal shared props:** only truly global browser state (`auth.user`, `flash`) belongs in `HandleInertiaRequests::share()`. Page-specific data belongs in the controller's `Inertia::render()` call.
- **Types live in `resources/js/types/index.ts`** for shared shapes (`SharedProps`, `User`, `CompanySummary`) or alongside feature pages for page-specific props.
- **Use Inertia's `useForm`, `<Link>`, and `<Head>`** rather than manual `fetch()` calls for authenticated web flows.
- **Layouts:** authenticated pages wrap content in `AppLayout`; unauthenticated pages use `GuestLayout`.
- **Pages are eagerly globbed** in `resources/js/app.tsx` (`./Pages/**/*.tsx`). Creating a new `.tsx` file under `resources/js/Pages/` automatically registers it.

---

## Database & Migrations

- **One migration per schema change.** Never edit already-shared migrations; always add a new additive migration.
- **Always define both `up()` and `down()`** where practical.
- **Avoid coupling migrations to mutable Eloquent models** (use `DB::table(...)` / `Schema::...` so future model namespace or cast changes cannot break old migrations).
- **Maintain SQLite + PostgreSQL compatibility:** tests run on SQLite while production runs on PostgreSQL.

---

## Testing Conventions

- **Feature tests (`tests/Feature/`)** cover full HTTP flows (API, Inertia, Filament, auth, policies, migrations) using `RefreshDatabase` and factories.
- **Unit tests (`tests/Unit/`)** cover pure contracts, helpers, and isolated logic.
- `Tests\TestCase` calls `$this->withoutVite()` by default so Inertia tests run without a Vite server. Use `$this->withVite()` only when explicitly testing manifest resolution.
- Always test failure and authorisation paths (`401`, `403`, `404`, `422`, `429`), not just happy paths.
- Name test methods descriptively: `test_an_owner_cannot_update_another_company()`.

### Pre-PR Verification Gate

```bash
./vendor/bin/pint --test && php artisan test && npm run typecheck && npm run build
```
