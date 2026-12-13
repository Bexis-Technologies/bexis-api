# BEXIS Backend — Developer Handoff Guide

This guide is for the three product developers building BEXIS features on top of the modular monolith + Inertia foundation in `bexis-api`.

> **What is already built:** Core foundation (`Identity`, `Company`, `Waitlist`, `Notifications`, `Shared`), preserved `/api/v1` endpoints, Filament `/admin`, Inertia + React + TypeScript shell (`/login`, `/logout`, `/dashboard`), company-scoped tenancy/policy primitives, and the Billing entitlements contract seam.
>
> **What is intentionally NOT built yet:** Recruitment workflows, Jobs, Candidates, Applications, Assessments, Behavioural Intelligence, Billing implementation, full Dashboard UI, and Inertia registration/verification/password-reset pages.

---

## 1. Module Ownership Map

### Active Modules (implemented foundation)

| Module | Path | Owns |
|---|---|---|
| **Identity** | `app/Modules/Identity` | `User`, `EmailVerificationToken`, `PasswordResetToken`, `TeamInvitation`, `RoleName`, `Permission`, email verification, password reset, Inertia session login/logout, `access-admin-panel` gate, `Gate::before` Super Admin bypass |
| **Company** | `app/Modules/Company` | `Company`, `CompanySize`, `CompanyStatus`, company registration, `BelongsToCompany` trait (`forCompany()`), `CompanyPolicy` |
| **Waitlist** | `app/Modules/Waitlist` | `WaitlistEntry`, `WaitlistType`, public waitlist signup (`/api/v1/waitlist`), admin CSV export (`/admin/waitlist/export`), Filament `WaitlistEntryResource` (independent of `Identity` & `Company`) |
| **Notifications** | `app/Modules/Notifications` | `Recipient` & `NotificationSender` contracts, `MailNotificationSender`, Mailables, `SendEmailVerificationCode` listener |
| **Shared** | `app/Shared` | `ApiResponse`, `AppException` hierarchy, `ForceJsonResponse`, `HandleInertiaRequests`, `SetLocale`, `EntitlementsContract`, `NullEntitlements`, `SharedServiceProvider` |

### Planned Future Modules (create only when building them)

Do **not** create empty directories ahead of time. When a feature begins, create the module following the exact same structure and register its ServiceProvider in `bootstrap/providers.php`:

- `Jobs` / `Recruitment` — job postings, pipelines, hiring stages
- `Candidates` — candidate profiles and portal
- `Applications` — job applications, stage transitions, screening
- `Assessments` — assessment instruments, test items, candidate attempts, raw scoring
- `BehaviouralIntelligence` — derived behavioural profiles, signals, and hiring insights computed from assessment outputs (kept separate from `Assessments`)
- `Billing` — plans, subscriptions, payment provider integration, and a real implementation of `App\Shared\Contracts\EntitlementsContract`

---

## 2. Recommended Division of Responsibilities (3 Developers)

To minimise merge conflicts, split work along module and surface boundaries:

| Developer | Primary Domain Ownership | Key Starting Deliverables |
|---|---|---|
| **Developer 1 — Identity, Company & App Shell** | `Identity`, `Company`, Inertia auth flows & workspace shell | Inertia `/register` (resolving `bexis-web`'s CTA target), email verification & password reset Inertia pages (reusing existing `Identity`/`Company` Actions), company onboarding & settings UI, team invitations (`TeamInvitation` flow), replacing `DashboardController` + `Pages/Dashboard.tsx` |
| **Developer 2 — Recruitment Core** | New modules: `Jobs`, `Candidates`, `Applications` | Job CRUD (API + Inertia), hiring pipeline stages, candidate management, application workflow, company-scoped policies using `BelongsToCompany` and quota checks via `EntitlementsContract` |
| **Developer 3 — Assessments, Behavioural Intelligence & Admin/Platform** | New modules: `Assessments`, `BehaviouralIntelligence`, later `Billing` & Filament expansions | Assessment instrument/scoring domain, separate Behavioural Intelligence insight domain, Filament admin resources (e.g. Company verification workflow moving `CompanyStatus::Pending` -> `Active`), queue worker enablement when ready |

---

## 3. How to Add Common Building Blocks

### Adding a New Module

1. Create `app/Modules/<ModuleName>/` with only the folders you need (`Models/`, `Actions/`, `Data/`, `Http/`, `Policies/`, `Providers/`, `Routes/`).
2. Add `app/Modules/<ModuleName>/Providers/<ModuleName>ServiceProvider.php`:
   - Bind repositories in `register()`.
   - Register policies via `Gate::policy(...)` and listeners via `Event::listen(...)` in `boot()`.
3. Register the provider in `bootstrap/providers.php`.
4. Mount its route files using `require` (never `require_once`) in `routes/api.php` (inside the `v1` prefix) and/or `routes/web.php`.
5. If the module adds Filament resources, add a `->discoverResources(...)` entry in `app/Providers/Filament/AdminPanelProvider.php`.

### Adding an Inertia Page

1. Create a React component under `resources/js/Pages/<Area>/<PageName>.tsx` (e.g. `resources/js/Pages/Jobs/Index.tsx`). `resources/js/app.tsx` eagerly discovers all `.tsx` files under `resources/js/Pages/`.
2. Wrap authenticated screens in `AppLayout` and public auth screens in `GuestLayout`.
3. Add a thin controller inside the owning module (`app/Modules/<Module>/Http/Controllers/`) that calls an Action or scoped query and returns `Inertia::render('Jobs/Index', [...])`.
4. Mount the route **inside** the `Route::middleware([HandleInertiaRequests::class])` group in `routes/web.php` (with `auth` or `guest` middleware as appropriate).
5. Run `npm run typecheck && npm run build`.

### Adding a `/api/v1` Endpoint

1. Add a Form Request (`rules()`, `authorize()`, `toDto()`), an Action (`execute()`), an API Resource, and a thin invokable Controller inside your module.
2. Return responses using `App\Shared\Http\ApiResponse::success(...)` / `error(...)`.
3. Register the route in `app/Modules/<Module>/Routes/api.php` with an explicit name, `auth:sanctum` (if authenticated), and appropriate `throttle:` middleware.
4. **Never break existing `/api/v1` routes, route names, throttle limits, or response shapes.**

### Adding Company-Scoped Models & Policies

1. Include a `company_id` foreign key column (indexed) on every tenant-owned table.
2. Add `use App\Modules\Company\Concerns\BelongsToCompany;` to the model and exclude `company_id` from `#[Fillable]` (assign via relationship or trusted server code).
3. Always scope queries explicitly with `Model::query()->forCompany($user->company_id)`.
4. Create `app/Modules/<Module>/Policies/<Model>Policy.php` verifying `$user->company_id !== null && $user->company_id === $record->company_id` (plus any role/permission checks).
5. Register the policy with `Gate::policy(...)` in the module's ServiceProvider.
6. Write a Feature test proving a user from Company A receives `403` when accessing Company B's record, and a `SuperAdmin` can still access it.

### Checking Future Billing Entitlements

Inject `App\Shared\Contracts\EntitlementsContract` into Actions or policies that enforce plan limits:

```php
if (! $this->entitlements->withinLimit($company->id, 'active_jobs', $activeJobCount)) {
    throw new UnauthorizedException('Your plan limit for active jobs has been reached.');
}
```

`NullEntitlements` currently allows all features and imposes no limits. When the `Billing` module is built, swap the binding in `SharedServiceProvider` (or `BillingServiceProvider`) without modifying callers.

### Cross-Module Communication & Notifications

- **Events:** Dispatch domain events from Actions *after* `DB::transaction()` commits; listen in the reacting module's `ServiceProvider::boot()`.
- **Email:** Implement `App\Modules\Notifications\Contracts\Recipient` on any model that can receive email, and inject `App\Modules\Notifications\Contracts\NotificationSender` into your Action.
- **No direct cross-module Model coupling for writes:** expose an Action or contract rather than mutating another module's tables directly.

### Writing Tests

- Feature tests go under `tests/Feature/<Module>/` using `RefreshDatabase` and factories.
- Unit tests go under `tests/Unit/<Module>/`.
- For Inertia routes, use `Inertia\Testing\AssertableInertia`:
  ```php
  $this->actingAs($user)
      ->get('/dashboard')
      ->assertOk()
      ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
  ```
- Keep Filament tests asserting `->assertHeaderMissing('X-Inertia')` so middleware isolation regressions are caught immediately.

---

## 4. Coordination-Sensitive Files

Avoid editing these files concurrently without coordinating across all three developers:

- `bootstrap/providers.php` — module provider registry
- `bootstrap/app.php` — middleware & `AppException` status mapping
- `routes/api.php` and `routes/web.php` — top-level route loaders & Inertia middleware boundary
- `app/Shared/Http/Middleware/HandleInertiaRequests.php` — global Inertia shared props
- `resources/js/types/index.ts` and `resources/js/Layouts/AppLayout.tsx` — shared frontend shell & types
- `app/Providers/Filament/AdminPanelProvider.php` — Filament panel & resource discovery
- `database/seeders/RoleSeeder.php` — platform role/permission matrix
- `composer.json`, `package.json`, `vite.config.ts`, `tsconfig.json`, `Dockerfile`, `render.yaml`

---

## 5. Outstanding Integration & Platform Items

1. **`bexis-web` `/register` CTA destination:** The public Next.js marketing site (`bexis-web/lib/app-url.ts`) points Sign Up / Create Company Account / Apply Now CTAs to `${NEXT_PUBLIC_APP_URL}/register` (and Login to `/login`). `/login` is live in `bexis-api`, while `GET /register` is intentionally left for Developer 1 to implement as an Inertia page delegating to `RegisterCompanyAction`.
2. **API login/logout/me endpoints:** Not added during foundation work to avoid expanding the `/api/v1` surface without product sign-off. Coordinate and add them additively when mobile or external API clients need them.
3. **Queue worker before async jobs/mail:** `Dockerfile` and `render.yaml` currently run web + migrations only (`php-fpm` + `nginx`). Provision a Render background worker before making mailables or jobs asynchronous.
4. **Render production env vars:** `render.yaml` now sets `SESSION_DRIVER=database`. Ensure `APP_KEY`, database credentials (`DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), mail credentials, and (if seeding) `ADMIN_EMAIL` / `ADMIN_PASSWORD` are configured in Render's environment dashboard.
5. **Frontend lint/format tooling in `bexis-api`:** `npm run typecheck` (`tsc --noEmit`) is wired, while ESLint/Prettier for `resources/js/` can be added once frontend feature work ramps up.
6. **Scheduled cleanup:** Legacy unused schema/methods noted in the architecture audit (`TeamInvitation` until invitations ship, `two_factor_*`/`oauth_provider*` columns, `exports` table, `SetLocale` middleware, `docs/docs.tech-debt.md` model helpers) were preserved intact to avoid breaking migrations or future slices.
