<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use App\Modules\Waitlist\Enums\WaitlistType;
use App\Modules\Waitlist\Models\WaitlistEntry;
use Database\Seeders\AdminSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Verifies Filament administration remains role-gated, discovers module-owned
 * resources, stays isolated from Inertia middleware, and seeds admins safely.
 */
final class FilamentAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_the_filament_login_page(): void
    {
        $this->get('/admin/waitlist-entries')
            ->assertRedirect('/admin/login');
    }

    public function test_a_non_admin_user_cannot_access_filament(): void
    {
        $company = Company::factory()->active()->create();
        $user = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();

        $this->actingAs($user)
            ->get('/admin')
            ->assertForbidden();

        $this->actingAs($user)
            ->get('/admin/waitlist-entries')
            ->assertForbidden();
    }

    public function test_a_super_admin_can_access_filament_and_waitlist_resource_without_inertia(): void
    {
        WaitlistEntry::create([
            'type' => WaitlistType::Employer,
            'name' => 'Grace Hopper',
            'email' => 'grace@example.test',
            'company' => 'Navy Co',
        ]);

        $admin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($admin)
            ->get('/admin/waitlist-entries')
            ->assertOk()
            ->assertSee('Grace Hopper')
            ->assertSee("I'm hiring");

        // Confirm HandleInertiaRequests does not touch Filament responses.
        $response->assertHeaderMissing('X-Inertia');
    }

    public function test_admin_seeder_skips_when_environment_credentials_are_unset(): void
    {
        $this->seed(RoleSeeder::class);

        config()->set('admin.email', null);
        config()->set('admin.password', null);

        $this->seed(AdminSeeder::class);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_admin_seeder_creates_super_admin_idempotently(): void
    {
        $this->seed(RoleSeeder::class);

        config()->set('admin.email', 'admin@example.test');
        config()->set('admin.name', 'Platform Admin');
        config()->set('admin.password', 'initial-secret-123');

        $this->seed(AdminSeeder::class);

        $admin = User::query()->where('email', 'admin@example.test')->first();
        $this->assertNotNull($admin);
        $this->assertTrue($admin->hasRole(RoleName::SuperAdmin->value));
        $this->assertTrue($admin->hasVerifiedEmail());
        $this->assertTrue(Hash::check('initial-secret-123', (string) $admin->password));

        // Re-seeding with a different password must not overwrite the existing account's password.
        config()->set('admin.password', 'different-secret-456');
        $this->seed(AdminSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $this->assertTrue(Hash::check('initial-secret-123', (string) $admin->fresh()->password));
    }
}
