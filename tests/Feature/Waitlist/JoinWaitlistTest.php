<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Modules\Notifications\Mail\WaitlistConfirmationMail;
use App\Modules\Waitlist\Enums\WaitlistType;
use App\Modules\Waitlist\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Contract coverage for POST /api/v1/waitlist (route: waitlist.join).
 *
 * Verifies the public API response envelope, conditional employer company
 * validation, idempotent repeat submissions, confirmation mail delivery via
 * NotificationSender, and the 5/min IP throttle.
 */
final class JoinWaitlistTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_candidate_can_join_the_waitlist_without_a_company(): void
    {
        Mail::fake();

        $this->postJson(route('waitlist.join'), [
            'type' => WaitlistType::Candidate->value,
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.test',
        ])
            ->assertCreated()
            ->assertExactJson([
                'success' => true,
                'message' => "You're on the list. We'll email you when we launch.",
                'data' => null,
            ]);

        $entry = WaitlistEntry::query()->where('email', 'ada@example.test')->first();
        $this->assertNotNull($entry);
        $this->assertSame(WaitlistType::Candidate, $entry->type);
        $this->assertNull($entry->company);
        $this->assertNotNull($entry->confirmation_sent_at);

        Mail::assertSent(WaitlistConfirmationMail::class, fn (WaitlistConfirmationMail $mail): bool => $mail->hasTo('ada@example.test'));
    }

    public function test_an_employer_must_provide_a_company_name(): void
    {
        Mail::fake();

        $this->postJson(route('waitlist.join'), [
            'type' => WaitlistType::Employer->value,
            'name' => 'Grace Hopper',
            'email' => 'grace@example.test',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['company']);

        $this->assertDatabaseCount('waitlist_entries', 0);
        Mail::assertNothingSent();
    }

    public function test_an_employer_can_join_with_a_company_name(): void
    {
        Mail::fake();

        $this->postJson(route('waitlist.join'), [
            'type' => WaitlistType::Employer->value,
            'name' => 'Grace Hopper',
            'email' => 'grace@example.test',
            'company' => 'Navy Co',
        ])
            ->assertCreated()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('waitlist_entries', [
            'email' => 'grace@example.test',
            'type' => WaitlistType::Employer->value,
            'company' => 'Navy Co',
        ]);

        Mail::assertSent(WaitlistConfirmationMail::class, 1);
    }

    public function test_repeat_submission_is_idempotent_and_does_not_resend_email(): void
    {
        Mail::fake();

        $payload = [
            'type' => WaitlistType::Candidate->value,
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.test',
        ];

        $this->postJson(route('waitlist.join'), $payload)->assertCreated();
        $this->postJson(route('waitlist.join'), $payload)->assertCreated();

        $this->assertDatabaseCount('waitlist_entries', 1);
        Mail::assertSent(WaitlistConfirmationMail::class, 1);
    }

    public function test_it_rate_limits_after_five_requests_per_minute(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('waitlist.join'), [])->assertUnprocessable();
        }

        $this->postJson(route('waitlist.join'), [])->assertStatus(429);
    }
}
