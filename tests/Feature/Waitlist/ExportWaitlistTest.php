<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Modules\Identity\Models\User;
use App\Modules\Waitlist\Enums\WaitlistType;
use App\Modules\Waitlist\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Security coverage for GET /admin/waitlist/export.
 *
 * The waitlist holds personal data, so this route must never be public. These
 * tests pin all three states: guest (redirect to login), authenticated
 * non-admin (403) and Bexis staff (CSV download).
 */
final class ExportWaitlistTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_public_waitlist_export_route_is_removed(): void
    {
        $this->get('/waitlist/export')->assertNotFound();
    }

    public function test_a_guest_is_redirected_to_the_login_page(): void
    {
        $this->get('/admin/waitlist/export')
            ->assertRedirect(route('login'));
    }

    public function test_an_authenticated_non_admin_is_forbidden(): void
    {
        $user = User::factory()->create(); // verified, but no admin role

        $this->actingAs($user)
            ->get('/admin/waitlist/export')
            ->assertForbidden();
    }

    public function test_an_admin_downloads_a_csv_containing_the_entries(): void
    {
        WaitlistEntry::create([
            'type' => WaitlistType::Candidate,
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.test',
            'company' => null,
        ]);

        WaitlistEntry::create([
            'type' => WaitlistType::Employer,
            'name' => 'Grace Hopper',
            'email' => 'grace@example.test',
            'company' => 'Navy Co',
        ]);

        $admin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($admin)->get('/admin/waitlist/export');

        $response->assertOk()
            ->assertDownload('waitlist-export-'.now()->format('Y-m-d').'.csv')
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $csv = $response->streamedContent();

        // Parse rather than compare raw bytes: fputcsv quotes fields that need
        // it (values containing spaces/commas), so the on-wire text varies.
        $lines = array_values(array_filter(explode("\n", trim($csv))));

        $this->assertSame(
            ['Name', 'Email', 'Type', 'Company', 'Signed Up'],
            str_getcsv($lines[0], ',', '"', ''),
        );

        $rows = array_map(
            fn (string $line): array => str_getcsv($line, ',', '"', ''),
            array_slice($lines, 1),
        );

        // Newest first: Grace signed up second, so she appears first.
        $this->assertSame(
            ['Grace Hopper', 'grace@example.test', 'employer', 'Navy Co'],
            array_slice($rows[0], 0, 4),
        );
        $this->assertSame(
            ['Ada Lovelace', 'ada@example.test', 'candidate', ''],
            array_slice($rows[1], 0, 4),
        );
    }
}
