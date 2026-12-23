<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Modules\Company\Enums\CompanyStatus;
use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Repositories\CompanyMembershipRepositoryInterface;
use App\Modules\Identity\Support\ActiveCompanyContext;
use Database\Seeders\RoleSeeder;
use DomainException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * End-to-end security coverage for CORE-06B:
 * - One person holding different roles across Companies A, B, C AND an
 *   independent CandidateProfile simultaneously.
 * - Zero cross-company permission leakage across policies, middleware, and
 *   Inertia shared props.
 * - Active company context switching (`POST /employer/context`) and proof that
 *   active session context never authorizes access to another company or
 *   stateless `/api/*` routes.
 * - Partial company suspension, membership suspension/removal, and company
 *   deletion preserving the shared User, CandidateProfile, and other memberships.
 */
final class MultiCompanyMembershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Route::middleware(['web', 'auth', 'company.permission:'.Permission::CompanySettings->value])
            ->post('/_test/companies/{company}/settings', static fn (Company $company) => response()->json(['company_id' => $company->id]));

        // Non-model-bound {company} route to test strict scalar parameter validation (H-2).
        Route::middleware(['web', 'auth', 'company.permission:'.Permission::CompanySettings->value])
            ->post('/_test/raw-companies/{company}/settings', static fn (string $company) => response()->json(['company' => $company]));

        // Session-resolved web routes without {company} param to test fail-closed stale session handling (H-1).
        Route::middleware(['web', 'auth', 'company.active'])
            ->post('/_test/session-operational', static fn () => response()->json(['ok' => true]));

        Route::middleware(['web', 'auth', 'company.permission:'.Permission::CompanySettings->value])
            ->post('/_test/session-settings', static fn () => response()->json(['ok' => true]));

        Route::middleware(['web', 'auth', 'company.role:'.RoleName::CompanyOwner->value])
            ->post('/_test/session-owner-only', static fn () => response()->json(['ok' => true]));

        Route::middleware(['api', 'auth:sanctum', 'company.active', 'company.permission:'.Permission::JobsPublish->value])
            ->post('/api/_test/companies/{company}/publish', static fn (Company $company) => response()->json(['success' => true, 'company_id' => $company->id]));

        Route::middleware(['api', 'auth:sanctum', 'company.active'])
            ->get('/api/_test/no-explicit-company', static fn () => response()->json(['success' => true]));

        Route::middleware(['api', 'auth:sanctum', 'company.permission:'.Permission::CompanySettings->value])
            ->post('/api/_test/raw-companies/{company}/settings', static fn (string $company) => response()->json(['company' => $company]));
    }

    public function test_one_user_can_hold_independent_roles_across_three_companies_and_a_candidate_profile_without_leakage(): void
    {
        $companyA = Company::factory()->active()->create(['name' => 'Alpha Corp']);
        $companyB = Company::factory()->active()->create(['name' => 'Beta Corp']);
        $companyC = Company::factory()->active()->create(['name' => 'Gamma Corp']);
        $companyD = Company::factory()->active()->create(['name' => 'Delta Corp']);

        // One person: Admin in A, HR Manager in B, Recruiter in C, plus CandidateProfile; no relation to D.
        $user = User::factory()
            ->candidate()
            ->memberOf($companyA, RoleName::Administrator, jobTitle: 'Operations Admin')
            ->memberOf($companyB, RoleName::HrManager, jobTitle: 'Head of People')
            ->memberOf($companyC, RoleName::Recruiter, jobTitle: 'External Recruiter')
            ->create();

        // Company A (Administrator): settings/update yes, billing/ownership/jobs.publish no.
        $this->assertTrue($user->can('update', $companyA));
        $this->assertTrue($user->can('manageSettings', $companyA));
        $this->assertTrue($user->can('updateIntelligence', $companyA));
        $this->assertFalse($user->can('manageBilling', $companyA));
        $this->assertFalse($user->hasCompanyPermission($companyA, Permission::JobsPublish));

        // Company B (HR Manager): intelligence + jobs.publish yes, settings/update/billing no.
        $this->assertTrue($user->can('view', $companyB));
        $this->assertTrue($user->can('updateIntelligence', $companyB));
        $this->assertTrue($user->hasCompanyPermission($companyB, Permission::JobsPublish));
        $this->assertFalse($user->can('update', $companyB));
        $this->assertFalse($user->can('manageSettings', $companyB));
        $this->assertFalse($user->can('manageBilling', $companyB));

        // Company C (Recruiter): view + draft jobs yes, intelligence update / publish / settings no.
        $this->assertTrue($user->can('view', $companyC));
        $this->assertTrue($user->hasCompanyPermission($companyC, Permission::JobsCreate));
        $this->assertTrue($user->hasCompanyPermission($companyC, Permission::JobsUpdateDraft));
        $this->assertFalse($user->can('updateIntelligence', $companyC));
        $this->assertFalse($user->can('manageSettings', $companyC));
        $this->assertFalse($user->hasCompanyPermission($companyC, Permission::JobsPublish));

        // Company D (non-member): everything denied.
        $this->assertFalse($user->can('view', $companyD));
        $this->assertFalse($user->hasCompanyPermission($companyD, Permission::CompanyView));

        // Stateless API middleware checks target company independently — zero cross-company bleed.
        Sanctum::actingAs($user);
        $this->postJson("/api/_test/companies/{$companyA->id}/publish")->assertForbidden(); // Admin lacks jobs.publish
        $this->postJson("/api/_test/companies/{$companyB->id}/publish")->assertOk();        // HR Manager has jobs.publish
        $this->postJson("/api/_test/companies/{$companyC->id}/publish")->assertForbidden(); // Recruiter lacks jobs.publish
        $this->postJson("/api/_test/companies/{$companyD->id}/publish")->assertForbidden(); // Non-member
    }

    public function test_active_company_context_switching_scopes_inertia_props_and_never_escalates_other_companies(): void
    {
        $companyA = Company::factory()->active()->create(['name' => 'Alpha Corp']);
        $companyB = Company::factory()->active()->create(['name' => 'Beta Corp']);
        $companyC = Company::factory()->suspended()->create(['name' => 'Suspended Corp']);
        $companyD = Company::factory()->active()->create(['name' => 'Stranger Corp']);

        $user = User::factory()
            ->candidate()
            ->memberOf($companyA, RoleName::Administrator)
            ->memberOf($companyB, RoleName::Recruiter)
            ->memberOf($companyC, RoleName::CompanyOwner)
            ->create();

        // Default employer dashboard selects first eligible company (Alpha Corp — Administrator).
        $this->actingAs($user)
            ->get('/employer/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employer/Dashboard')
                ->where('company.id', $companyA->id)
                ->where('company.name', 'Alpha Corp')
                ->where('auth.user.company_id', $companyA->id)
                ->where('auth.user.has_candidate_profile', true)
                ->where('auth.user.roles', [RoleName::Administrator->value])
                ->where('auth.active_context.company_id', $companyA->id)
                ->where('auth.active_context.role', RoleName::Administrator->value)
                ->has('auth.memberships', 2) // Suspended Corp excluded from eligible memberships
                ->where('auth.user.permissions', fn ($perms) => collect($perms)->contains(Permission::CompanySettings->value)
                    && ! collect($perms)->contains(Permission::CandidateProfileView->value))
            );

        // Even while active_company_id is Company A (Administrator), targeting Company B's settings route fails!
        $this->actingAs($user)
            ->post("/_test/companies/{$companyA->id}/settings")
            ->assertOk();

        $this->actingAs($user)
            ->post("/_test/companies/{$companyB->id}/settings")
            ->assertForbidden();

        // Switch active company context to Beta Corp (Recruiter).
        $this->actingAs($user)
            ->post('/employer/context', ['company_id' => $companyB->id])
            ->assertRedirect(route('employer.dashboard'))
            ->assertSessionHas(ActiveCompanyContext::SESSION_KEY, $companyB->id)
            ->assertSessionHas('status');

        // Employer dashboard now reflects Beta Corp (Recruiter) with zero Alpha Corp admin permissions.
        $this->actingAs($user)
            ->get('/employer/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employer/Dashboard')
                ->where('company.id', $companyB->id)
                ->where('company.name', 'Beta Corp')
                ->where('auth.user.company_id', $companyB->id)
                ->where('auth.user.roles', [RoleName::Recruiter->value])
                ->where('auth.user.permissions', fn ($perms) => collect($perms)->contains(Permission::JobsCreate->value)
                    && ! collect($perms)->contains(Permission::CompanySettings->value))
            );

        // Visiting Candidate portal exposes ONLY Candidate permissions, never employer permissions.
        $this->actingAs($user)
            ->get('/candidate/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Candidate/Dashboard')
                ->where('auth.user.company_id', null)
                ->where('auth.user.roles', [RoleName::Candidate->value])
                ->where('auth.active_context.portal', 'candidate')
                ->where('auth.user.permissions', fn ($perms) => collect($perms)->contains(Permission::CandidateProfileView->value)
                    && ! collect($perms)->contains(Permission::CompanyView->value))
            );

        // Cannot switch active context to a suspended company or non-member company.
        $this->actingAs($user)
            ->post('/employer/context', ['company_id' => $companyC->id])
            ->assertForbidden();

        $this->actingAs($user)
            ->post('/employer/context', ['company_id' => $companyD->id])
            ->assertForbidden();
    }

    public function test_stateless_api_routes_never_use_web_session_active_company_and_require_explicit_company(): void
    {
        $company = Company::factory()->active()->create();
        $user = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();

        // Even if web session holds active_company_id, stateless API route without explicit company fails closed.
        Sanctum::actingAs($user);
        $this->withSession([ActiveCompanyContext::SESSION_KEY => $company->id])
            ->getJson('/api/_test/no-explicit-company')
            ->assertForbidden()
            ->assertJsonPath('success', false);

        // Providing explicit X-Company-Id header resolves and validates active membership for that company.
        $this->withHeader(ActiveCompanyContext::HEADER_NAME, (string) $company->id)
            ->getJson('/api/_test/no-explicit-company')
            ->assertOk();

        // Explicit X-Company-Id for another company fails closed.
        $otherCompany = Company::factory()->active()->create();
        $this->withHeader(ActiveCompanyContext::HEADER_NAME, (string) $otherCompany->id)
            ->getJson('/api/_test/no-explicit-company')
            ->assertForbidden();
    }

    public function test_suspending_removing_or_deleting_one_company_preserves_user_candidate_profile_and_other_memberships(): void
    {
        $companyA = Company::factory()->active()->create(['name' => 'Alpha Corp']);
        $companyB = Company::factory()->active()->create(['name' => 'Beta Corp']);

        $user = User::factory()
            ->candidate()
            ->memberOf($companyA, RoleName::CompanyOwner)
            ->memberOf($companyB, RoleName::HrManager)
            ->create();

        // 1) Company A gets suspended while user had Company A selected in session.
        $this->actingAs($user)
            ->withSession([ActiveCompanyContext::SESSION_KEY => $companyA->id])
            ->get('/employer/dashboard')
            ->assertOk();

        $companyA->forceFill(['status' => CompanyStatus::Suspended])->save();

        // User can still log in and access Beta Corp and Candidate portal; stale session falls back to Beta Corp.
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('employer.dashboard'));

        $this->get('/employer/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('company.id', $companyB->id)
                ->where('company.name', 'Beta Corp')
            );
        $this->get('/candidate/dashboard')->assertOk();

        // 2) Membership in Company B is suspended -> Employer portal blocked, but Candidate portal still works!
        $user->memberships()
            ->where('company_id', $companyB->id)
            ->update(['status' => MembershipStatus::Suspended->value, 'suspended_at' => now()]);

        $this->get('/employer/dashboard')->assertForbidden();
        $this->get('/candidate/dashboard')->assertOk();

        // 3) Deleting Company A cascades ONLY Company A's membership, never the User or CandidateProfile or Company B's row!
        $companyA->delete();

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('candidate_profiles', ['user_id' => $user->id, 'status' => 'active']);
        $this->assertDatabaseMissing('company_memberships', ['user_id' => $user->id, 'company_id' => $companyA->id]);
        $this->assertDatabaseHas('company_memberships', ['user_id' => $user->id, 'company_id' => $companyB->id]);
    }

    public function test_stale_or_revoked_session_company_fails_closed_on_authorization_middleware_without_fallback_or_session_mutation(): void
    {
        $companyA = Company::factory()->active()->create(['name' => 'Alpha Corp']);
        $companyB = Company::factory()->active()->create(['name' => 'Beta Corp']);

        // User is Recruiter in Company A and Founder (CompanyOwner) in Company B.
        $user = User::factory()
            ->memberOf($companyA, RoleName::Recruiter)
            ->memberOf($companyB, RoleName::CompanyOwner)
            ->create();

        // Suspend membership in Company A while active_company_id still points to Company A.
        $user->memberships()
            ->where('company_id', $companyA->id)
            ->update(['status' => MembershipStatus::Suspended->value, 'suspended_at' => now()]);

        // All three authorization middlewares MUST fail closed (403) instead of pivoting to Company B,
        // and MUST NOT mutate active_company_id in the session.
        foreach (['/_test/session-operational', '/_test/session-settings', '/_test/session-owner-only'] as $uri) {
            $this->actingAs($user)
                ->withSession([ActiveCompanyContext::SESSION_KEY => $companyA->id])
                ->post($uri)
                ->assertForbidden()
                ->assertSessionHas(ActiveCompanyContext::SESSION_KEY, $companyA->id);
        }

        // Unauthorized context switch attempt must also leave existing active_company_id untouched.
        $this->actingAs($user)
            ->withSession([ActiveCompanyContext::SESSION_KEY => $companyB->id])
            ->post('/employer/context', ['company_id' => $companyA->id])
            ->assertForbidden()
            ->assertSessionHas(ActiveCompanyContext::SESSION_KEY, $companyB->id);

        // Missing or malformed session active_company_id fails closed on authorization routes.
        foreach ([null, '0', '-1', '1.5', '1e2', '01', 'abc'] as $badSessionValue) {
            $session = $badSessionValue === null ? [] : [ActiveCompanyContext::SESSION_KEY => $badSessionValue];

            $this->flushSession();
            $response = $this->actingAs($user)
                ->withSession($session)
                ->post('/_test/session-operational')
                ->assertForbidden();

            if ($badSessionValue === null) {
                $response->assertSessionMissing(ActiveCompanyContext::SESSION_KEY);
            } else {
                $response->assertSessionHas(ActiveCompanyContext::SESSION_KEY, $badSessionValue);
            }
        }
    }

    public function test_malformed_route_company_parameter_and_header_fail_closed_without_fallthrough(): void
    {
        $companyA = Company::factory()->active()->create();
        $user = User::factory()->memberOf($companyA, RoleName::CompanyOwner)->create();

        $malformedIds = ['0', '-1', '1.5', '1e2', '01', 'abc'];

        // Even with BOTH a valid X-Company-Id header AND valid session active_company_id,
        // malformed {company} route parameters must fail closed (never fall through).
        foreach ($malformedIds as $badId) {
            $this->actingAs($user)
                ->withSession([ActiveCompanyContext::SESSION_KEY => $companyA->id])
                ->withHeader(ActiveCompanyContext::HEADER_NAME, (string) $companyA->id)
                ->post("/_test/raw-companies/{$badId}/settings")
                ->assertForbidden()
                ->assertSessionHas(ActiveCompanyContext::SESSION_KEY, $companyA->id);

            Sanctum::actingAs($user);
            $this->withHeader(ActiveCompanyContext::HEADER_NAME, (string) $companyA->id)
                ->postJson("/api/_test/raw-companies/{$badId}/settings")
                ->assertForbidden();
        }

        // Valid strict positive integer string succeeds on the same route.
        $this->actingAs($user)
            ->post("/_test/raw-companies/{$companyA->id}/settings")
            ->assertOk();

        // Malformed X-Company-Id headers must fail closed and never fall back to web session.
        foreach (['', '   ', '0', '-1', '1.5', '1e2', '01', 'abc'] as $badHeader) {
            $this->actingAs($user)
                ->withSession([ActiveCompanyContext::SESSION_KEY => $companyA->id])
                ->withHeader(ActiveCompanyContext::HEADER_NAME, $badHeader)
                ->post('/_test/session-operational')
                ->assertForbidden()
                ->assertSessionHas(ActiveCompanyContext::SESSION_KEY, $companyA->id);

            Sanctum::actingAs($user);
            $this->withHeader(ActiveCompanyContext::HEADER_NAME, $badHeader)
                ->getJson('/api/_test/no-explicit-company')
                ->assertForbidden();
        }
    }

    public function test_membership_mutation_invariants_protect_valid_company_roles_and_last_active_owner_even_under_super_admin(): void
    {
        $companyA = Company::factory()->active()->create();
        $companyB = Company::factory()->active()->create();

        $superAdmin = User::factory()->superAdmin()->create();
        $ownerA1 = User::factory()->memberOf($companyA, RoleName::CompanyOwner)->create();
        $recruiterA = User::factory()->memberOf($companyA, RoleName::Recruiter)->create();
        $ownerB1 = User::factory()->memberOf($companyB, RoleName::CompanyOwner)->create();

        /** @var CompanyMembershipRepositoryInterface $repository */
        $repository = app(CompanyMembershipRepositoryInterface::class);

        /** @var CompanyMembership $ownerA1Membership */
        $ownerA1Membership = $ownerA1->activeMembershipFor($companyA);
        /** @var CompanyMembership $recruiterAMembership */
        $recruiterAMembership = $recruiterA->activeMembershipFor($companyA);
        /** @var CompanyMembership $ownerB1Membership */
        $ownerB1Membership = $ownerB1->activeMembershipFor($companyB);

        // Authenticate as SuperAdmin (bypasses Laravel policies via Gate::before) — domain invariants MUST still hold!
        $this->actingAs($superAdmin);

        // 1) Non-company roles (Candidate, SuperAdmin) can NEVER be assigned to CompanyMembership.
        foreach ([RoleName::Candidate, RoleName::SuperAdmin] as $invalidRole) {
            try {
                $repository->changeRole($recruiterAMembership, $invalidRole);
                $this->fail("Expected InvalidArgumentException for role [{$invalidRole->value}].");
            } catch (InvalidArgumentException) {
                // Expected.
            }

            $invalidRoleModel = Role::findByName($invalidRole->value, 'web');
            try {
                $recruiterAMembership->forceFill(['role_id' => $invalidRoleModel->id])->save();
                $this->fail("Expected model guard InvalidArgumentException for role [{$invalidRole->value}].");
            } catch (InvalidArgumentException) {
                // Expected.
            }
        }

        // 2) Sole active owner in Company A cannot be demoted, suspended, removed, or deleted (even though Company B has an owner).
        foreach ([
            fn () => $repository->changeRole($ownerA1Membership, RoleName::Administrator),
            fn () => $repository->suspend($ownerA1Membership),
            fn () => $repository->remove($ownerA1Membership),
            fn () => $ownerA1Membership->delete(),
        ] as $operation) {
            try {
                $operation();
                $this->fail('Expected DomainException protecting last active company owner.');
            } catch (DomainException) {
                // Expected.
            }
        }

        $this->assertTrue($ownerA1Membership->fresh()->isActive());
        $this->assertTrue($ownerA1Membership->fresh()->isCompanyOwner());

        // 3) Cross-company isolation: Company A's owner never satisfies Company B's last-owner requirement.
        try {
            $repository->remove($ownerB1Membership);
            $this->fail('Expected DomainException protecting Company B sole active owner.');
        } catch (DomainException) {
            // Expected.
        }

        // 4) Adding a second active owner allows demoting/removing the first owner,
        //    and immediately blocks removing the remaining owner (serializing last-two-owner mutations).
        $ownerA2 = User::factory()->memberOf($companyA, RoleName::CompanyOwner)->create();
        /** @var CompanyMembership $ownerA2Membership */
        $ownerA2Membership = $ownerA2->activeMembershipFor($companyA);

        $removedFirst = $repository->remove($ownerA1Membership);
        $this->assertSame(MembershipStatus::Removed, $removedFirst->status);
        $this->assertNotNull($removedFirst->removed_at);

        // Second concurrent/sequential attempt on the remaining owner MUST fail.
        try {
            $repository->remove($ownerA2Membership);
            $this->fail('Expected DomainException when attempting to remove the remaining active owner.');
        } catch (DomainException) {
            // Expected.
        }

        $this->assertSame(1, $repository->countActiveOwners($companyA));

        // 5) Valid role change, suspension, and inactive-membership mutation refusal.
        $promoted = $repository->changeRole($recruiterAMembership, RoleName::HrManager);
        $this->assertTrue($promoted->hasRole(RoleName::HrManager));

        $suspended = $repository->suspend($promoted);
        $this->assertSame(MembershipStatus::Suspended, $suspended->status);
        $this->assertNotNull($suspended->suspended_at);

        try {
            $repository->changeRole($suspended, RoleName::Recruiter);
            $this->fail('Expected DomainException when mutating an inactive membership.');
        } catch (DomainException) {
            // Expected.
        }
    }

    public function test_user_resource_hides_orphaned_legacy_spatie_roles_and_keeps_multi_company_roles_contextual(): void
    {
        $companyA = Company::factory()->active()->create();
        $companyB = Company::factory()->active()->create();
        $companyC = Company::factory()->active()->create();

        // 1) Legacy user with an untouched global company role pivot in model_has_roles and zero memberships.
        $anomalous = User::factory()->create();
        $recruiterRole = Role::findByName(RoleName::Recruiter->value, 'web');
        DB::table('model_has_roles')->insert([
            'role_id' => $recruiterRole->id,
            'model_type' => User::class,
            'model_id' => $anomalous->id,
        ]);

        $anomalousPayload = (new UserResource($anomalous->fresh()))->toArray(Request::create('/api/v1/email/verify', 'POST'));
        $this->assertSame([], $anomalousPayload['roles']);

        // 2) Single-company user retains legacy /api/v1 compatibility without X-Company-Id.
        $singleOwner = User::factory()->memberOf($companyA, RoleName::CompanyOwner)->create();
        $singlePayload = (new UserResource($singleOwner))->toArray(Request::create('/api/v1/register', 'POST'));
        $this->assertSame([RoleName::CompanyOwner->value], $singlePayload['roles']);

        // 3) Multi-company + Candidate user does NOT get a flattened union without explicit company context.
        $multiUser = User::factory()
            ->candidate()
            ->memberOf($companyA, RoleName::Administrator)
            ->memberOf($companyB, RoleName::Recruiter)
            ->create();

        $noContextPayload = (new UserResource($multiUser))->toArray(Request::create('/api/v1/email/verify', 'POST'));
        $this->assertSame([RoleName::Candidate->value], $noContextPayload['roles']);

        // With explicit X-Company-Id for Company A -> only Company A's role (+ candidate).
        $companyARequest = Request::create('/api/v1/email/verify', 'POST');
        $companyARequest->headers->set(ActiveCompanyContext::HEADER_NAME, (string) $companyA->id);
        $companyAPayload = (new UserResource($multiUser))->toArray($companyARequest);
        $this->assertEqualsCanonicalizing(
            [RoleName::Administrator->value, RoleName::Candidate->value],
            $companyAPayload['roles'],
        );

        // With explicit X-Company-Id for Company B -> only Company B's role (+ candidate).
        $companyBRequest = Request::create('/api/v1/email/verify', 'POST');
        $companyBRequest->headers->set(ActiveCompanyContext::HEADER_NAME, (string) $companyB->id);
        $companyBPayload = (new UserResource($multiUser))->toArray($companyBRequest);
        $this->assertEqualsCanonicalizing(
            [RoleName::Recruiter->value, RoleName::Candidate->value],
            $companyBPayload['roles'],
        );

        // With explicit X-Company-Id for unauthorized Company C -> zero company roles leaked.
        $companyCRequest = Request::create('/api/v1/email/verify', 'POST');
        $companyCRequest->headers->set(ActiveCompanyContext::HEADER_NAME, (string) $companyC->id);
        $companyCPayload = (new UserResource($multiUser))->toArray($companyCRequest);
        $this->assertSame([RoleName::Candidate->value], $companyCPayload['roles']);

        // 4) Eager-loaded activeMemberships are reused without issuing a fresh company_memberships query.
        $loadedSingle = User::query()->with(['activeMemberships.role', 'candidateProfile', 'roles'])->findOrFail($singleOwner->id);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $loadedPayload = (new UserResource($loadedSingle))->toArray(Request::create('/api/v1/email/verify', 'POST'));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([RoleName::CompanyOwner->value], $loadedPayload['roles']);
        $this->assertSame(0, count($queries));

        // 5) Platform SuperAdmin still reports super_admin.
        $superAdmin = User::factory()->superAdmin()->create();
        $superPayload = (new UserResource($superAdmin))->toArray(Request::create('/api/v1/email/verify', 'POST'));
        $this->assertSame([RoleName::SuperAdmin->value], $superPayload['roles']);

        // 6) NEW-L1: Serializing ANOTHER user must NEVER disclose their private Candidate role
        //    to an employer, peer candidate, or SuperAdmin.
        $founderA = User::factory()->memberOf($companyA, RoleName::CompanyOwner)->create();
        $otherCandidate = User::factory()->candidate()->create();

        foreach ([$founderA, $otherCandidate, $superAdmin] as $viewer) {
            $viewerRequest = Request::create('/api/v1/email/verify', 'POST');
            $viewerRequest->headers->set(ActiveCompanyContext::HEADER_NAME, (string) $companyA->id);
            $viewerRequest->setUserResolver(static fn (): User => $viewer);

            $otherPayload = (new UserResource($multiUser))->toArray($viewerRequest);
            $this->assertNotContains(RoleName::Candidate->value, $otherPayload['roles']);
            $this->assertSame([RoleName::Administrator->value], $otherPayload['roles']);
        }

        // Self-view STILL includes Candidate role alongside the contextual company role.
        $selfRequest = Request::create('/api/v1/email/verify', 'POST');
        $selfRequest->headers->set(ActiveCompanyContext::HEADER_NAME, (string) $companyA->id);
        $selfRequest->setUserResolver(static fn (): User => $multiUser);

        $selfPayload = (new UserResource($multiUser))->toArray($selfRequest);
        $this->assertEqualsCanonicalizing(
            [RoleName::Administrator->value, RoleName::Candidate->value],
            $selfPayload['roles'],
        );
    }

    public function test_postgresql_owner_locking_query_avoids_aggregate_for_update_and_locks_parent_company_first(): void
    {
        $company = Company::factory()->active()->create();
        $owner1 = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();
        $owner2 = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();

        /** @var CompanyMembership $owner1Membership */
        $owner1Membership = $owner1->activeMembershipFor($company);
        $ownerRoleId = Role::findByName(RoleName::CompanyOwner->value, 'web')->id;

        // Compile the exact owner-locking query against Laravel's real PostgresGrammar
        // to prove it emits valid non-aggregate `SELECT "id" ... FOR UPDATE` SQL.
        /** @var Connection $connection */
        $connection = DB::connection();
        $pgGrammar = new PostgresGrammar($connection);

        $ownerQuery = CompanyMembership::query()
            ->select('id')
            ->forCompany($company->id)
            ->active()
            ->where('role_id', $ownerRoleId)
            ->where('id', '!=', $owner1Membership->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->toBase();

        $compiledPgSql = strtolower($pgGrammar->compileSelect($ownerQuery));
        $this->assertStringContainsString('for update', $compiledPgSql);
        $this->assertStringNotContainsString('count(', $compiledPgSql);
        $this->assertStringNotContainsString('aggregate', $compiledPgSql);

        // Execute the real repository mutation and inspect the executed SQL order:
        // parent `companies` row is selected before `company_memberships` owner IDs,
        // and no aggregate `count(*)` is used for owner checking.
        /** @var CompanyMembershipRepositoryInterface $repository */
        $repository = app(CompanyMembershipRepositoryInterface::class);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $repository->remove($owner1Membership);
        $executedSql = array_map(
            static fn (array $entry): string => strtolower((string) $entry['query']),
            DB::getQueryLog(),
        );
        DB::disableQueryLog();

        $companyLockIndex = null;
        $ownerIdsSelectIndex = null;
        foreach ($executedSql as $index => $sql) {
            if ($companyLockIndex === null && str_contains($sql, 'from "companies"') && str_contains($sql, 'where "companies"."id" = ?')) {
                $companyLockIndex = $index;
            }
            if (str_contains($sql, 'select "id" from "company_memberships"') && str_contains($sql, '"id" != ?')) {
                $ownerIdsSelectIndex = $index;
                $this->assertStringNotContainsString('count(', $sql);
            }
        }

        $this->assertNotNull($companyLockIndex, 'Expected parent companies row lock query.');
        $this->assertNotNull($ownerIdsSelectIndex, 'Expected non-aggregate owner IDs lock query.');
        $this->assertLessThan($ownerIdsSelectIndex, $companyLockIndex);
        $this->assertTrue($owner2->activeMembershipFor($company)?->isCompanyOwner() ?? false);
    }

    public function test_direct_model_owner_mutations_dirty_in_memory_deletes_and_non_web_guard_roles_are_rejected(): void
    {
        $companyA = Company::factory()->active()->create();
        $companyB = Company::factory()->active()->create();

        $superAdmin = User::factory()->superAdmin()->create();
        $owner1 = User::factory()->memberOf($companyA, RoleName::CompanyOwner)->create();
        // Add a second active owner so we prove direct unlocked model mutations are blocked
        // EVEN WHEN two owners exist (preventing concurrent bypass of repository locking).
        User::factory()->memberOf($companyA, RoleName::CompanyOwner)->create();
        $recruiter = User::factory()->memberOf($companyA, RoleName::Recruiter)->create();

        /** @var CompanyMembership $owner1Membership */
        $owner1Membership = $owner1->activeMembershipFor($companyA);
        /** @var CompanyMembership $recruiterMembership */
        $recruiterMembership = $recruiter->activeMembershipFor($companyA);
        $recruiterRole = Role::findByName(RoleName::Recruiter->value, 'web');

        $this->actingAs($superAdmin);

        // 1) Updating non-sensitive job_title on an owner membership still works cleanly.
        $owner1Membership->update(['job_title' => 'Co-Founder & CEO']);
        $this->assertSame('Co-Founder & CEO', $owner1Membership->fresh()->job_title);

        // 2) Direct unlocked Eloquent save/delete on an active owner MUST fail (even with 2 owners).
        $directMutations = [
            'demote_role' => static function () use ($owner1Membership, $recruiterRole): void {
                $owner1Membership->fresh()->forceFill(['role_id' => $recruiterRole->id])->save();
            },
            'suspend_status' => static function () use ($owner1Membership): void {
                $owner1Membership->fresh()->forceFill(['status' => MembershipStatus::Suspended])->save();
            },
            'move_company' => static function () use ($owner1Membership, $companyB): void {
                $owner1Membership->fresh()->forceFill(['company_id' => $companyB->id])->save();
            },
            'direct_delete' => static function () use ($owner1Membership): void {
                $owner1Membership->fresh()->delete();
            },
            'dirty_in_memory_delete_bypass_attempt' => static function () use ($owner1Membership, $recruiterRole): void {
                $dirty = $owner1Membership->fresh();
                $dirty->status = MembershipStatus::Removed;
                $dirty->role_id = $recruiterRole->id;
                $dirty->delete();
            },
        ];

        foreach ($directMutations as $label => $mutation) {
            try {
                $mutation();
                $this->fail("Expected DomainException blocking direct owner mutation [{$label}].");
            } catch (DomainException) {
                // Expected.
            }
        }

        $this->assertTrue($owner1Membership->fresh()->isActive());
        $this->assertTrue($owner1Membership->fresh()->isCompanyOwner());

        // 3) Role lookup enforces guard_name = 'web' (non-web guard role with matching name is rejected).
        $sanctumRole = Role::query()->create([
            'name' => RoleName::Recruiter->value,
            'guard_name' => 'sanctum',
        ]);

        try {
            $recruiterMembership->forceFill(['role_id' => $sanctumRole->id])->save();
            $this->fail('Expected InvalidArgumentException rejecting non-web guard role.');
        } catch (InvalidArgumentException) {
            // Expected.
        }
    }

    public function test_duplicate_x_company_id_headers_fail_closed_without_mutating_session(): void
    {
        $companyA = Company::factory()->active()->create();
        $companyB = Company::factory()->active()->create();

        $user = User::factory()
            ->memberOf($companyA, RoleName::CompanyOwner)
            ->memberOf($companyB, RoleName::CompanyOwner)
            ->create();

        /** @var ActiveCompanyContext $context */
        $context = app(ActiveCompanyContext::class);

        // Two separate X-Company-Id header values on the same request must fail closed.
        $duplicateHeaderRequest = Request::create('/api/_test/no-explicit-company', 'GET');
        $duplicateHeaderRequest->headers->set(
            ActiveCompanyContext::HEADER_NAME,
            [(string) $companyA->id, (string) $companyB->id],
        );
        $this->assertNull($context->resolveForRequest($duplicateHeaderRequest, $user));

        // Comma-separated duplicate header value over real HTTP must fail closed on both web and API
        // without mutating existing session active_company_id.
        $commaHeader = "{$companyA->id}, {$companyB->id}";

        $this->actingAs($user)
            ->withSession([ActiveCompanyContext::SESSION_KEY => $companyA->id])
            ->withHeader(ActiveCompanyContext::HEADER_NAME, $commaHeader)
            ->post('/_test/session-operational')
            ->assertForbidden()
            ->assertSessionHas(ActiveCompanyContext::SESSION_KEY, $companyA->id);

        Sanctum::actingAs($user);
        $this->withHeader(ActiveCompanyContext::HEADER_NAME, $commaHeader)
            ->getJson('/api/_test/no-explicit-company')
            ->assertForbidden();
    }

    public function test_candidate_routes_and_super_admin_do_not_mutate_active_company_session_in_inertia(): void
    {
        $companyA = Company::factory()->active()->create();
        $companyB = Company::factory()->active()->create();
        $dualUser = User::factory()
            ->candidate()
            ->memberOf($companyA, RoleName::HrManager)
            ->create();

        // Visiting Candidate portal must NOT write active_company_id into session.
        $this->actingAs($dualUser)
            ->get('/candidate/dashboard')
            ->assertOk()
            ->assertSessionMissing(ActiveCompanyContext::SESSION_KEY)
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.active_context.portal', 'candidate')
                ->where('auth.user.company_id', null)
            );

        // NEW-L3: Dual-identity user visiting Employer dashboard with an invalid/unauthorized
        // X-Company-Id header must NEVER receive Candidate portal context or candidate permissions.
        $this->actingAs($dualUser)
            ->withSession([ActiveCompanyContext::SESSION_KEY => $companyA->id])
            ->withHeader(ActiveCompanyContext::HEADER_NAME, (string) $companyB->id)
            ->get('/employer/dashboard')
            ->assertOk()
            ->assertSessionHas(ActiveCompanyContext::SESSION_KEY, $companyA->id)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employer/Dashboard')
                ->where('company', null)
                ->where('auth.active_context.portal', 'employer')
                ->where('auth.active_context.company_id', null)
                ->where('auth.user.roles', [])
                ->where('auth.user.permissions', [])
            );

        // SuperAdmin receives clean platform admin context with no tenant memberships resolved.
        $superAdmin = User::factory()->superAdmin()->create();
        $this->flushSession();
        $this->actingAs($superAdmin)
            ->get('/employer/dashboard')
            ->assertOk()
            ->assertSessionMissing(ActiveCompanyContext::SESSION_KEY)
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.active_context.portal', 'admin')
                ->where('auth.user.is_super_admin', true)
                ->where('auth.memberships', [])
            );
    }
}
