<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The watchlist.
 *
 * Reception is screened automatically — nobody has to remember to check a
 * list. Any staff member can raise a flag the moment something happens; an
 * admin confirms it afterwards.
 */
class BlacklistTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
    }

    private function guest(string $name = 'Trouble Guest', string $phone = '01712345678'): Client
    {
        return Client::create([
            'name' => $name, 'phone' => $phone,
            'user_id' => $this->admin->id, 'intake_at' => now(),
        ]);
    }

    // ── Raising a flag ──────────────────────────────────────────────────

    public function test_any_staff_member_can_flag_someone_immediately(): void
    {
        $guest = $this->guest();

        $this->actingAs($this->staff)->post(route('blacklist.flag', $guest), [
            'reason' => 'Abusive to reception on 4 Aug',
        ])->assertRedirect();

        $guest->refresh();
        $this->assertTrue($guest->isFlagged());
        $this->assertFalse($guest->isFlagConfirmed(), 'Staff flags await admin confirmation.');
        $this->assertSame('Abusive to reception on 4 Aug', $guest->blacklist_reason);
        $this->assertSame($this->staff->id, $guest->blacklisted_by);
    }

    public function test_an_admin_flag_is_confirmed_on_the_spot(): void
    {
        $guest = $this->guest();

        $this->actingAs($this->admin)->post(route('blacklist.flag', $guest), ['reason' => 'Repeated trespass']);

        $guest->refresh();
        $this->assertTrue($guest->isFlagConfirmed());
        $this->assertSame($this->admin->id, $guest->blacklist_confirmed_by);
    }

    public function test_a_reason_is_required(): void
    {
        $guest = $this->guest();

        $this->actingAs($this->staff)->post(route('blacklist.flag', $guest), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->assertFalse($guest->fresh()->isFlagged());
    }

    // ── Confirming and clearing ─────────────────────────────────────────

    public function test_an_admin_confirms_a_staff_flag(): void
    {
        $guest = $this->guest();
        $this->actingAs($this->staff)->post(route('blacklist.flag', $guest), ['reason' => 'Incident']);

        $this->actingAs($this->admin)->patch(route('blacklist.confirm', $guest))->assertRedirect();

        $guest->refresh();
        $this->assertTrue($guest->isFlagConfirmed());
        // The original reporter is preserved.
        $this->assertSame($this->staff->id, $guest->blacklisted_by);
        $this->assertSame($this->admin->id, $guest->blacklist_confirmed_by);
    }

    public function test_staff_can_confirm_and_clear(): void
    {
        // Reversed 2026-08-09 on explicit instruction — confirm/clear were
        // admin-only before, which is what made flag+confirm a genuine
        // two-person check rather than a formality.
        $guest = $this->guest();
        $this->actingAs($this->staff)->post(route('blacklist.flag', $guest), ['reason' => 'Incident']);

        $this->actingAs($this->staff)->patch(route('blacklist.confirm', $guest))->assertRedirect();
        $this->assertTrue($guest->fresh()->isFlagConfirmed());

        $this->actingAs($this->staff)->patch(route('blacklist.clear', $guest))->assertRedirect();
        $this->assertFalse($guest->fresh()->isFlagConfirmed());
    }

    public function test_clearing_removes_the_flag_but_keeps_the_reason_on_record(): void
    {
        $guest = $this->guest();
        $this->actingAs($this->admin)->post(route('blacklist.flag', $guest), ['reason' => 'What happened']);

        $this->actingAs($this->admin)->patch(route('blacklist.clear', $guest))->assertRedirect();

        $guest->refresh();
        $this->assertFalse($guest->isFlagged());
        $this->assertSame('What happened', $guest->blacklist_reason, 'Removing someone is not erasing what happened.');
    }

    public function test_flagging_twice_is_a_no_op(): void
    {
        $guest = $this->guest();
        $this->actingAs($this->admin)->post(route('blacklist.flag', $guest), ['reason' => 'First reason']);
        $this->actingAs($this->staff)->post(route('blacklist.flag', $guest), ['reason' => 'Second reason']);

        $this->assertSame('First reason', $guest->fresh()->blacklist_reason);
    }

    // ── Automatic screening ─────────────────────────────────────────────

    public function test_the_phone_lookup_reports_a_flagged_guest(): void
    {
        $guest = $this->guest('Flagged Person');
        $this->actingAs($this->admin)->post(route('blacklist.flag', $guest), ['reason' => 'Refused to leave']);

        $res = $this->actingAs($this->staff)
            ->getJson(route('clients.lookup', ['phone' => '01712345678']))
            ->assertOk();

        $this->assertTrue($res->json('0.flagged'));
        $this->assertSame('confirmed', $res->json('0.flag_status'));
        $this->assertSame('Refused to leave', $res->json('0.flag_reason'));
    }

    public function test_an_unflagged_guest_is_reported_as_clear(): void
    {
        $this->guest('Fine Person');

        $res = $this->actingAs($this->staff)
            ->getJson(route('clients.lookup', ['phone' => '01712345678']))->assertOk();

        $this->assertFalse($res->json('0.flagged'));
    }

    public function test_the_guest_record_shows_a_warning_banner(): void
    {
        $guest = $this->guest('Banner Guest');
        $this->actingAs($this->admin)->post(route('blacklist.flag', $guest), ['reason' => 'Security incident']);

        $this->actingAs($this->staff)->get(route('clients.show', $guest))
            ->assertOk()
            ->assertSee('On the watchlist')
            ->assertSee('Security incident');
    }

    public function test_the_guest_list_marks_flagged_people(): void
    {
        $guest = $this->guest('Listed Guest');
        $guest->visits()->create(['visit_date' => today()]);
        $this->actingAs($this->admin)->post(route('blacklist.flag', $guest), ['reason' => 'Incident']);

        $this->actingAs($this->staff)->get('/clients')
            ->assertOk()
            ->assertSee('Listed Guest')
            ->assertSee('Watchlist');
    }

    // ── The channel ─────────────────────────────────────────────────────

    public function test_the_watchlist_channel_separates_pending_from_confirmed(): void
    {
        $pending = $this->guest('Pending Person', '01711111111');
        $this->actingAs($this->staff)->post(route('blacklist.flag', $pending), ['reason' => 'Awaiting review']);

        $confirmed = $this->guest('Confirmed Person', '01722222222');
        $this->actingAs($this->admin)->post(route('blacklist.flag', $confirmed), ['reason' => 'Already reviewed']);

        // Drop the "added to the watchlist" flash, or the name it contains
        // shows up on the next page and defeats the assertions below.
        $this->flushSession();

        $this->actingAs($this->admin)->get(route('blacklist.index', ['status' => 'pending']))
            ->assertOk()->assertSee('Pending Person')->assertDontSee('Confirmed Person');

        $this->actingAs($this->admin)->get(route('blacklist.index', ['status' => 'confirmed']))
            ->assertOk()->assertSee('Confirmed Person')->assertDontSee('Pending Person');
    }

    public function test_staff_can_view_the_channel_but_not_act_on_it(): void
    {
        $guest = $this->guest('Some Guest');
        $this->actingAs($this->admin)->post(route('blacklist.flag', $guest), ['reason' => 'Incident']);

        // Reception needs to be able to look, just not to confirm or clear.
        $this->actingAs($this->staff)->get(route('blacklist.index'))
            ->assertOk()
            ->assertSee('Some Guest')
            ->assertDontSee('Confirm</button>', false);
    }
}
