<?php

declare(strict_types=1);

namespace Tests\Feature\Inertia;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * End-to-end coverage for the Inertia + session-auth foundation.
 *
 * These routes are web-only and deliberately separate from the /api/v1
 * contract, which keeps using Sanctum bearer tokens.
 */
final class InertiaAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_sees_the_login_page(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('auth.user', null)
            );
    }

    public function test_the_root_url_redirects_a_guest_to_login(): void
    {
        $this->get('/')
            ->assertRedirect(route('login'));
    }

    public function test_the_root_url_redirects_a_signed_in_user_to_the_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('dashboard'));
    }

    public function test_a_user_can_sign_in_with_a_session(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_credentials_are_rejected_without_signing_in(): void
    {
        $user = User::factory()->create();

        $this->from('/login')
            ->post('/login', [
                'email' => $user->email,
                'password' => 'not-the-password',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_the_dashboard_requires_authentication(): void
    {
        $this->get('/dashboard')
            ->assertRedirect(route('login'));
    }

    public function test_a_signed_in_user_sees_the_dashboard_with_their_company(): void
    {
        $company = Company::factory()->active()->create();
        $user = User::factory()->owner()->create(['company_id' => $company->id]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('auth.user.email', $user->email)
                ->where('company.name', $company->name)
                ->where('company.status', 'active')
                ->where('company.is_verified', true)
            );
    }

    public function test_a_user_can_sign_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_inertia_root_view_resolves_compiled_vite_manifest_when_present(): void
    {
        if (! file_exists(public_path('build/manifest.json'))) {
            $this->markTestSkipped('Compiled Vite manifest not present in public/build.');
        }

        $this->withVite();

        $this->get('/login')
            ->assertOk()
            ->assertSee('/build/assets/', false);
    }
}
