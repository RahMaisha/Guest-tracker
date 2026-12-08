<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Follow-up state is client-level: "contact this guest again on date X".
 * Logging a visit must not quietly undo a follow-up that was already dealt
 * with, or the reminders fire all over again.
 */
class FollowupTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function guestWithCompletedFollowup(): Client
    {
        $client = Client::create([
            'name'          => 'Followed Up Guest',
            'user_id'       => $this->user->id,
            'intake_at'     => now()->subMonth(),
            'followup_date' => today()->addDays(2),
        ]);

        $this->actingAs($this->user)->patch("/clients/{$client->id}/followup-complete");

        return $client->fresh();
    }

    public function test_a_completed_followup_stays_completed_when_a_visit_is_logged(): void
    {
        $client = $this->guestWithCompletedFollowup();
        $this->assertNotNull($client->followup_completed_at, 'precondition');

        // Guest drops in again; nothing about the follow-up is mentioned.
        $this->actingAs($this->user)
            ->post("/clients/{$client->id}/visits", ['meeting_purpose' => 'Unrelated chat'])
            ->assertRedirect();

        $this->assertNotNull(
            $client->fresh()->followup_completed_at,
            'Logging an unrelated visit re-opened a follow-up that was already done.'
        );
    }

    public function test_reminder_flags_are_not_reset_by_an_unrelated_visit(): void
    {
        $client = Client::create([
            'name'                     => 'Reminded Guest',
            'user_id'                  => $this->user->id,
            'intake_at'                => now()->subMonth(),
            'followup_date'            => today()->addDay(),
            'reminder_day_before_sent' => true,
        ]);

        $this->actingAs($this->user)
            ->post("/clients/{$client->id}/visits", ['meeting_purpose' => 'Just passing by'])
            ->assertRedirect();

        $this->assertTrue(
            (bool) $client->fresh()->reminder_day_before_sent,
            'Reminder already sent for this date should not be queued to send again.'
        );
    }

    public function test_setting_a_new_followup_date_does_reopen_it(): void
    {
        $client = $this->guestWithCompletedFollowup();

        // A fresh date is a genuinely new follow-up, so it should reset.
        $this->actingAs($this->user)->post("/clients/{$client->id}/visits", [
            'meeting_purpose' => 'Agreed to talk again',
            'followup_date'   => today()->addDays(10)->toDateString(),
        ])->assertRedirect();

        $client->refresh();
        $this->assertNull($client->followup_completed_at);
        $this->assertSame(today()->addDays(10)->toDateString(), $client->followup_date->toDateString());
        $this->assertFalse((bool) $client->reminder_day_before_sent);
    }

    public function test_the_reminder_sent_flag_actually_persists(): void
    {
        $client = Client::create([
            'name' => 'Flag Guest', 'user_id' => $this->user->id,
            'intake_at' => now(), 'followup_date' => today()->addDay(),
        ]);

        // This is exactly what SendFollowupReminders does after notifying.
        // It was a silent no-op, so every run re-sent the same reminder.
        $client->update(['reminder_day_before_sent' => true]);

        $this->assertTrue((bool) $client->fresh()->reminder_day_before_sent);
    }

    public function test_each_visit_keeps_its_own_followup_date_for_history(): void
    {
        $client = Client::create([
            'name' => 'History Guest', 'user_id' => $this->user->id, 'intake_at' => now()->subMonth(),
        ]);

        $this->actingAs($this->user)->post("/clients/{$client->id}/visits", [
            'meeting_purpose' => 'First', 'followup_date' => '2026-09-01',
        ]);
        $this->actingAs($this->user)->post("/clients/{$client->id}/visits", [
            'meeting_purpose' => 'Second', 'followup_date' => '2026-10-01',
        ]);

        // The per-visit record is preserved even though the client carries
        // only the current one.
        $dates = $client->visits()->whereNotNull('followup_date')->pluck('followup_date')
            ->map(fn ($d) => $d->toDateString())->all();

        $this->assertContains('2026-09-01', $dates);
        $this->assertContains('2026-10-01', $dates);
        $this->assertSame('2026-10-01', $client->fresh()->followup_date->toDateString());
    }
}
