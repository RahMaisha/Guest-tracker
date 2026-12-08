<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Employee;
use App\Models\IdCard;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the findings from the QA pass. Each test pins a behaviour that was
 * wrong once, so it cannot quietly come back.
 */
class QaRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function staff(): User
    {
        return User::factory()->create(['role' => 'staff', 'is_active' => true]);
    }

    // ── Data loss ───────────────────────────────────────────────────────

    public function test_deleting_a_user_keeps_their_guests_and_visits(): void
    {
        $admin  = $this->admin();
        $author = $this->staff();

        $client = Client::create(['name' => 'Kept Guest', 'user_id' => $author->id, 'intake_at' => now()]);
        $visit  = Visit::create(['client_id' => $client->id, 'visit_date' => today(), 'status' => Visit::CHECKED_IN]);

        $this->actingAs($admin)->delete(route('admin.users.destroy', $author));

        $this->assertNull(User::find($author->id), 'the account is removed');
        $client->refresh();
        $this->assertNotNull($client, 'the guest record survives');
        $this->assertNull($client->deleted_at, 'and is not even soft-deleted');
        $this->assertNull($client->user_id, 'it is simply detached from the removed account');
        $this->assertNotNull(Visit::find($visit->id), 'their visits survive too');
    }

    public function test_self_service_account_deletion_is_refused(): void
    {
        $user   = $this->staff();
        $client = Client::create(['name' => 'Still Here', 'user_id' => $user->id, 'intake_at' => now()]);

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull(User::find($user->id), 'the account is untouched');
        $this->assertNotNull(Client::find($client->id), 'and so are their guests');
    }

    // ── The profile screen actually renders ─────────────────────────────

    public function test_the_profile_page_shows_its_forms(): void
    {
        $user = $this->staff();

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Change Password')
            ->assertSee('name="current_password"', false)
            ->assertSee('Your Details')
            ->assertDontSee('Delete Account');
    }

    // ── Stakeholders can be linked to a login ───────────────────────────

    public function test_an_admin_can_link_a_staff_record_to_a_login_account(): void
    {
        $admin = $this->admin();
        $host  = $this->staff();

        $this->actingAs($admin)->get(route('admin.employees.create'))
            ->assertOk()
            ->assertSee('name="user_id"', false)
            ->assertSee('Login Account');

        $this->actingAs($admin)->post(route('admin.employees.store'), [
            'name' => 'The MD', 'user_id' => $host->id,
            'is_stakeholder' => '1', 'is_active' => '1',
        ])->assertRedirect();

        $employee = Employee::where('name', 'The MD')->firstOrFail();
        $this->assertSame($host->id, $employee->user_id);

        // Which is what makes the queue reachable and the decision authorised.
        $this->actingAs($host)->get(route('stakeholder.index'))->assertOk();

        $guest = Client::create(['name' => 'Their Guest', 'user_id' => $admin->id, 'intake_at' => now()]);
        $this->actingAs($admin)->post(route('visits.store', $guest), ['host_id' => $employee->id]);
        $visit = Visit::where('client_id', $guest->id)->firstOrFail();
        $this->assertSame(Visit::PENDING, $visit->status);

        $this->actingAs($host)->patch(route('visits.approve', $visit))->assertRedirect();
        $this->assertSame(Visit::APPROVED, $visit->fresh()->status);
    }

    public function test_one_login_cannot_be_claimed_by_two_staff_records(): void
    {
        $admin = $this->admin();
        $host  = $this->staff();

        Employee::create(['name' => 'First', 'user_id' => $host->id, 'is_active' => true]);

        $this->actingAs($admin)->post(route('admin.employees.store'), [
            'name' => 'Second', 'user_id' => $host->id, 'is_active' => '1',
        ])->assertSessionHasErrors('user_id');
    }

    public function test_a_stakeholder_without_a_login_is_flagged_on_the_staff_list(): void
    {
        $admin = $this->admin();
        Employee::create(['name' => 'Unreachable Boss', 'is_stakeholder' => true, 'is_active' => true]);

        $this->actingAs($admin)->get(route('admin.employees.index'))
            ->assertOk()
            ->assertSee('No login');
    }

    // ── Watchlist reaches the desk ──────────────────────────────────────

    public function test_the_attendance_board_flags_a_watchlisted_guest(): void
    {
        $admin = $this->admin();
        $desk  = $this->staff();

        $guest = Client::create(['name' => 'Barred Guest', 'user_id' => $admin->id, 'intake_at' => now()]);
        $this->actingAs($admin)->post(route('blacklist.flag', $guest), ['reason' => 'Threatened staff']);

        $this->actingAs($desk)->post(route('visits.store', $guest));

        $this->actingAs($desk)->get(route('visits.index'))
            ->assertOk()
            ->assertSee('Barred Guest')
            ->assertSee('Watchlist')
            ->assertSee('Threatened staff');
    }

    /**
     * Live production bug (2026-08-09): a guest checked in, then an admin
     * soft-deleted their client record from Manage Clients (not a merge —
     * `absorb()` reassigns visits first, so that path was already safe).
     * `Visit::client()` was a plain belongsTo, which — like every Eloquent
     * relation to a SoftDeletes model — silently excludes trashed rows, so
     * $visit->client came back null. Blade then crashed the *entire*
     * Attendance board on `route('clients.show', null)`, not just that row —
     * front desk lost the whole screen over one archived guest. Same
     * `$visit->client` pattern exists on the Interview channel and
     * Stakeholder queue; all three are covered here.
     */
    public function test_attendance_survives_a_visits_client_being_soft_deleted(): void
    {
        $admin = $this->admin();
        $desk  = $this->staff();

        $guest = Client::create(['name' => 'Later Deleted Guest', 'user_id' => $admin->id, 'intake_at' => now()]);
        $this->actingAs($desk)->post(route('visits.store', $guest));

        $this->actingAs($admin)->delete(route('clients.destroy', $guest));
        $this->assertTrue($guest->fresh()->trashed());

        $response = $this->actingAs($desk)->get(route('visits.index'))
            ->assertOk()
            ->assertSee('Later Deleted Guest');

        // The guest's own record is unreachable once archived (clients.show
        // route-model-binds normally, so it 404s on a trashed client — same
        // as it always has). The row must not link there: a dead "View"
        // button is a much smaller problem than the crash above, but still
        // a bug. Assert the name renders as plain text, not a broken link.
        $response->assertDontSee(route('clients.show', $guest->id), false);
    }

    // ── Access control ──────────────────────────────────────────────────

    public function test_an_admin_cannot_demote_or_deactivate_themselves(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => 'Renamed', 'email' => $admin->email, 'role' => 'staff',
        ])->assertRedirect();

        $admin->refresh();
        $this->assertSame('Renamed', $admin->name, 'ordinary edits still apply');
        $this->assertSame('admin', $admin->role, 'but the role is untouched');
        $this->assertTrue((bool) $admin->is_active, 'and so is access');
    }

    public function test_registering_id_cards_is_open_to_any_staff(): void
    {
        // Reversed 2026-08-09 on explicit instruction — was admin-only.
        $staff = $this->staff();

        $this->actingAs($staff)->get(route('id-cards.create'))->assertOk();
        $this->actingAs($staff)->post(route('id-cards.store'), ['card_number' => '900'])
            ->assertRedirect();
        $this->assertNotNull(IdCard::where('card_number', '900')->first());

        $this->actingAs($staff)->get(route('id-cards.index'))
            ->assertOk()
            ->assertSee('Register Cards');
    }

    public function test_removing_an_id_card_from_inventory_is_still_admin_only(): void
    {
        // Unlike registering, this was not part of the 2026-08-09 change.
        $card  = IdCard::create(['card_number' => '901']);
        $staff = $this->staff();

        $this->actingAs($staff)->delete(route('id-cards.destroy', $card))->assertForbidden();
        $this->assertNotNull(IdCard::find($card->id));

        $this->actingAs($this->admin())->delete(route('id-cards.destroy', $card))->assertRedirect();
        $this->assertNotNull($card->fresh()->deleted_at);
    }

    public function test_the_user_show_route_no_longer_exists(): void
    {
        $this->assertFalse(
            \Illuminate\Support\Facades\Route::has('admin.users.show'),
            'the route generated a 500 because there is no show() method'
        );
    }

    // ── Visit integrity ─────────────────────────────────────────────────

    public function test_a_repeat_tap_does_not_log_a_second_open_arrival(): void
    {
        $desk  = $this->staff();
        $guest = Client::create(['name' => 'Double Tap', 'user_id' => $desk->id, 'intake_at' => now()]);

        $this->actingAs($desk)->post(route('visits.store', $guest));
        $this->actingAs($desk)->post(route('visits.store', $guest));

        $this->assertSame(1, Visit::where('client_id', $guest->id)->count());
    }

    public function test_a_genuine_second_visit_after_checking_out_is_allowed(): void
    {
        $desk  = $this->staff();
        $guest = Client::create(['name' => 'Twice Today', 'user_id' => $desk->id, 'intake_at' => now()]);

        $this->actingAs($desk)->post(route('visits.store', $guest));
        $visit = Visit::where('client_id', $guest->id)->firstOrFail();
        $this->actingAs($desk)->patch(route('visits.checkIn', $visit));
        $this->actingAs($desk)->patch(route('visits.checkOut', $visit));

        $this->actingAs($desk)->post(route('visits.store', $guest));
        $this->assertSame(2, Visit::where('client_id', $guest->id)->count());
    }

    public function test_a_guest_in_the_building_cannot_be_declined(): void
    {
        $admin = $this->admin();
        $host  = Employee::create(['name' => 'Boss', 'is_stakeholder' => true, 'is_active' => true]);
        $guest = Client::create(['name' => 'Inside Guest', 'user_id' => $admin->id, 'intake_at' => now()]);

        $visit = Visit::create([
            'client_id' => $guest->id, 'host_id' => $host->id, 'visit_date' => today(),
            'status' => Visit::CHECKED_IN, 'check_in_at' => now(),
        ]);

        $this->actingAs($admin)->patch(route('visits.reject', $visit));

        $this->assertSame(Visit::CHECKED_IN, $visit->fresh()->status,
            'they stay visible in the building rather than becoming a phantom');
    }

    public function test_check_out_cannot_predate_check_in(): void
    {
        $desk  = $this->staff();
        $guest = Client::create(['name' => 'Time Traveller', 'user_id' => $desk->id, 'intake_at' => now()]);
        $visit = Visit::create([
            'client_id' => $guest->id, 'visit_date' => today(),
            'status' => Visit::CHECKED_IN, 'check_in_at' => now(),
        ]);

        $this->actingAs($desk)->patch(route('visits.checkOut', $visit), [
            'check_out_at' => now()->subHours(3)->toDateTimeString(),
        ])->assertSessionHasErrors('check_out_at');

        $this->assertNull($visit->fresh()->check_out_at);
    }

    public function test_a_past_dated_arrival_cannot_be_checked_in_today(): void
    {
        $desk  = $this->staff();
        $guest = Client::create(['name' => 'Old Arrival', 'user_id' => $desk->id, 'intake_at' => now()]);
        $visit = Visit::create([
            'client_id' => $guest->id, 'visit_date' => today()->subDays(3), 'status' => Visit::APPROVED,
        ]);

        $this->actingAs($desk)->patch(route('visits.checkIn', $visit));

        $this->assertNull($visit->fresh()->check_in_at,
            'stamping now() onto a three-day-old row would desync date and time');
    }

    // ── Audit trail ─────────────────────────────────────────────────────

    public function test_clearing_a_watchlist_flag_keeps_who_raised_it(): void
    {
        $admin = $this->admin();
        $c = Client::create(['name' => 'Cleared Person', 'user_id' => $admin->id, 'intake_at' => now()]);

        $this->actingAs($admin)->post(route('blacklist.flag', $c), ['reason' => 'An incident']);
        $this->actingAs($admin)->patch(route('blacklist.clear', $c));

        $c->refresh();
        $this->assertFalse($c->isFlagged(), 'no longer active');
        $this->assertSame('An incident', $c->blacklist_reason);
        $this->assertSame($admin->id, $c->blacklisted_by, 'who raised it is retained');
        $this->assertNotNull($c->blacklisted_at, 'and when');
    }

    // ── Signed-out screens ──────────────────────────────────────────────

    public function test_the_password_reset_link_renders(): void
    {
        $this->get(route('password.reset', ['token' => 'a-token', 'email' => 'x@y.test']))
            ->assertOk()
            ->assertSee('Choose a new password')
            ->assertSee('name="token"', false);
    }

    // ── One pagination control everywhere ───────────────────────────────

    public function test_every_paginated_screen_uses_the_same_control(): void
    {
        $admin = $this->admin();

        for ($i = 0; $i < 40; $i++) {
            Employee::create(['name' => "Staffer $i", 'is_active' => true]);
            Client::create(['name' => "Guest $i", 'user_id' => $admin->id, 'intake_at' => now()]);
        }

        foreach ([route('admin.employees.index'), route('clients.index')] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('pagination-nav', $html, "$url uses the app control");
            $this->assertStringContainsString('pag-btn', $html);
            $this->assertStringNotContainsString('sm:flex-1', $html, "$url leaks stock Tailwind markup");
            $this->assertStringNotContainsString('dark:bg-gray-800', $html);
        }
    }

    // ── No real mail accounts in this office ────────────────────────────

    public function test_reminders_use_the_bell_only_when_mail_is_not_configured(): void
    {
        config(['mail.default' => 'log']);

        $admin = $this->admin();
        $guest = Client::create([
            'name' => 'Due Tomorrow Guest', 'user_id' => $admin->id,
            'intake_at' => now(), 'followup_date' => today()->addDay(),
        ]);

        \Illuminate\Support\Facades\Mail::fake();
        $this->artisan('reminders:send-followups')->assertSuccessful();

        \Illuminate\Support\Facades\Mail::assertNothingSent();
        $this->assertSame(1, \DB::table('notifications')->count(), 'the bell still gets it');
        $this->assertTrue((bool) $guest->fresh()->reminder_day_before_sent, 'and it is marked sent');
    }

    public function test_a_reminder_is_not_marked_sent_twice(): void
    {
        $admin = $this->admin();
        Client::create([
            'name' => 'Once Only', 'user_id' => $admin->id,
            'intake_at' => now(), 'followup_date' => today(),
        ]);

        $this->artisan('reminders:send-followups')->assertSuccessful();
        $this->artisan('reminders:send-followups')->assertSuccessful();

        $this->assertSame(1, \DB::table('notifications')->count(),
            'a second cron tick must not re-notify');
    }

    public function test_the_login_screen_does_not_offer_an_emailed_reset(): void
    {
        config(['mail.default' => 'log']);

        $this->get('/login')
            ->assertOk()
            ->assertDontSee('Forgot password?')
            ->assertSee('Ask an administrator to reset it');
    }

    public function test_an_admin_can_reset_someone_elses_password(): void
    {
        $admin = $this->admin();
        $staff = $this->staff();

        $this->actingAs($admin)->put(route('admin.users.update', $staff), [
            'name' => $staff->name, 'email' => $staff->email, 'role' => 'staff',
            'is_active' => '1', 'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertRedirect();

        $this->assertTrue(
            \Illuminate\Support\Facades\Hash::check('newpassword123', $staff->fresh()->password),
            'the real recovery path works'
        );
    }

    public function test_the_reminder_command_survives_push_being_unconfigured(): void
    {
        // No web-push package and no VAPID keys — the office runs like this.
        config(['services.vapid.public_key' => null, 'services.vapid.private_key' => null]);
        $this->assertFalse(\App\Services\PushNotificationService::isConfigured());

        $admin = $this->admin();
        $guest = Client::create([
            'name' => 'Reminder Guest', 'user_id' => $admin->id,
            'intake_at' => now(), 'followup_date' => today(),
        ]);

        $this->artisan('reminders:send-followups')
            ->expectsOutputToContain('Reminder Guest')
            ->assertSuccessful();

        $this->assertTrue((bool) $guest->fresh()->reminder_due_today_sent);
        $this->assertSame(1, \DB::table('notifications')->count(),
            'the bell is the channel that has to work');
    }

    public function test_the_bell_shows_the_reminder_to_a_signed_in_user(): void
    {
        $admin = $this->admin();
        Client::create([
            'name' => 'Bell Guest', 'user_id' => $admin->id,
            'intake_at' => now(), 'followup_date' => today(),
        ]);

        $this->artisan('reminders:send-followups')->assertSuccessful();

        $this->actingAs($admin)->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonFragment(['message' => 'Follow-up with Bell Guest is due today']);
    }

    // ── Badge series ────────────────────────────────────────────────────

    public function test_badge_stock_is_counted_per_series(): void
    {
        $admin = $this->admin();

        // Visitor stock 1-30, interview stock in its own block.
        $this->actingAs($admin)->post(route('id-cards.store'), [
            'card_number' => '1', 'range_to' => '30', 'category' => IdCard::VISITOR,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('id-cards.store'), [
            'card_number' => '101', 'range_to' => '105', 'category' => IdCard::INTERVIEW,
        ])->assertRedirect();

        $stock = IdCard::stockBySeries();
        $this->assertSame(30, $stock[IdCard::VISITOR]['available']);
        $this->assertSame(5,  $stock[IdCard::INTERVIEW]['available']);

        // Hand out every interview badge; visitor stock must be unaffected.
        $guest = Client::create(['name' => 'Candidate', 'user_id' => $admin->id, 'intake_at' => now()]);
        foreach (IdCard::where('category', IdCard::INTERVIEW)->get() as $card) {
            $v = Visit::create(['client_id' => $guest->id, 'visit_date' => today(), 'status' => Visit::CHECKED_IN]);
            $card->issueTo($v, $admin->id);
        }

        $stock = IdCard::stockBySeries();
        $this->assertSame(0,  $stock[IdCard::INTERVIEW]['available'], 'the series that ran out');
        $this->assertSame(5,  $stock[IdCard::INTERVIEW]['out']);
        $this->assertSame(30, $stock[IdCard::VISITOR]['available'], 'is not masked by the other');

        // And the board says so rather than showing one blended total.
        $this->actingAs($admin)->get(route('id-cards.index'))
            ->assertOk()
            ->assertSee('none left to hand out');
    }

    public function test_a_new_card_knows_its_series_before_being_re_read(): void
    {
        // Column defaults do not reach the in-memory model — the trap that
        // once made a fresh card refuse to be issued.
        $card = IdCard::create(['card_number' => '201', 'category' => IdCard::INTERVIEW]);
        $this->assertSame(IdCard::INTERVIEW, $card->category);
        $this->assertTrue($card->isInterviewBadge());

        $plain = IdCard::create(['card_number' => '202']);
        $this->assertSame(IdCard::VISITOR, $plain->category, 'defaults to visitor stock');
        $this->assertTrue($plain->isAvailable());
    }

    public function test_existing_cards_were_backfilled_as_visitor_stock(): void
    {
        $card = IdCard::create(['card_number' => 'A-01']);
        $this->assertSame(IdCard::VISITOR, $card->fresh()->category);
    }

    public function test_the_board_can_be_filtered_to_one_series(): void
    {
        $admin = $this->admin();
        IdCard::create(['card_number' => '007', 'category' => IdCard::VISITOR]);
        IdCard::create(['card_number' => '107', 'category' => IdCard::INTERVIEW]);

        $this->actingAs($admin)->get(route('id-cards.index', ['category' => IdCard::INTERVIEW]))
            ->assertOk()->assertSee('107')->assertDontSee('007');

        $this->actingAs($admin)->get(route('id-cards.index', ['category' => IdCard::VISITOR]))
            ->assertOk()->assertSee('007')->assertDontSee('107');
    }

    public function test_the_desk_can_still_hand_over_either_series(): void
    {
        // Warn, never block: if the right series is empty the guest still moves.
        $admin = $this->admin();
        IdCard::create(['card_number' => '008', 'category' => IdCard::VISITOR]);
        IdCard::create(['card_number' => '108', 'category' => IdCard::INTERVIEW]);

        // The picker only appears beside a guest who is actually in.
        $guest = Client::create(['name' => 'Needs A Badge', 'user_id' => $admin->id, 'intake_at' => now()]);
        Visit::create([
            'client_id' => $guest->id, 'visit_date' => today(),
            'status' => Visit::CHECKED_IN, 'check_in_at' => now(),
        ]);

        $html = $this->actingAs($admin)->get(route('visits.index'))->getContent();
        $this->assertStringContainsString('<optgroup label="Visitor">', $html);
        $this->assertStringContainsString('<optgroup label="Interview">', $html);
    }

    // ── Carbon 3 signedness ─────────────────────────────────────────────

    public function test_only_a_follow_up_within_three_days_counts_as_soon(): void
    {
        $admin = $this->admin();

        $near = Client::create(['name' => 'Near', 'user_id' => $admin->id,
            'intake_at' => now(), 'followup_date' => today()->addDays(2)]);
        $far  = Client::create(['name' => 'Far', 'user_id' => $admin->id,
            'intake_at' => now(), 'followup_date' => today()->addDays(100)]);

        $this->assertTrue($near->isFollowupSoon(), 'two days out is soon');
        $this->assertFalse($far->isFollowupSoon(),
            'a hundred days out is not — diffInDays is signed in Carbon 3');
    }

    public function test_badge_and_dwell_durations_are_whole_minutes(): void
    {
        $admin = $this->admin();
        $guest = Client::create(['name' => 'Timed', 'user_id' => $admin->id, 'intake_at' => now()]);

        $visit = Visit::create([
            'client_id' => $guest->id, 'visit_date' => today(), 'status' => Visit::CHECKED_IN,
            'check_in_at' => now()->subMinutes(90)->subSeconds(20),
        ]);

        $this->assertIsInt($visit->dwellMinutes());
        $this->assertSame('1h 30m', $visit->dwellForHumans());

        $card  = IdCard::create(['card_number' => '301']);
        $issue = $card->issueTo($visit, $admin->id);
        $issue->update(['issued_at' => now()->subMinutes(75)->subSeconds(40)]);

        $this->assertSame('1h 15m', $issue->fresh()->heldForHumans());
    }

    // ── Dashboard figures must agree with each other ────────────────────

    public function test_dashboard_guest_breakdowns_exclude_candidates_like_the_total_does(): void
    {
        $admin = $this->admin();

        Client::create([
            'name' => 'Real Guest', 'user_id' => $admin->id, 'intake_at' => now(),
            'gender' => 'Male', 'age' => 40,
        ]);
        $realGuest = Client::where('name', 'Real Guest')->first();
        Visit::create(['client_id' => $realGuest->id, 'visit_date' => today(), 'status' => Visit::CHECKED_IN]);

        $this->actingAs($admin)->post(route('interviews.store'), [
            'name' => 'Only A Candidate', 'interview_role' => 'Driver',
        ]);
        Client::where('name', 'Only A Candidate')->first()->update(['gender' => 'Female', 'age' => 25]);

        // A fresh, unauthenticated-then-reauthenticated request avoids the
        // interview submission's own flash toast ("...logged for Driver.")
        // leaking the candidate's name into this response for an unrelated
        // reason.
        $this->flushSession();
        $html = $this->actingAs($admin)->get(route('dashboard'))->getContent();
        $body = substr($html, strpos($html, 'class="page-body"'));
        $recentEntries = substr($body, strpos($body, 'Recent Entries'));

        // EXPECTED FAILURE IF REGRESSED: Female Guests (or Avg. Age) would
        // count the candidate while Total Guests does not, so the tiles on
        // one screen would disagree with each other.
        $this->assertMatchesRegularExpression(
            '/<div class="stat-value">1<\/div>\s*<div class="stat-label">Total Guests/', $body);
        $this->assertMatchesRegularExpression(
            '/<div class="stat-value">0<\/div>\s*<div class="stat-label">Female Guests/', $body,
            'the candidate must not be counted as a Female Guest');
        $this->assertMatchesRegularExpression(
            '/<div class="stat-value">40<\/div>\s*<div class="stat-label">Avg\. Age/', $body,
            'the average must be the real guest alone, not averaged with the candidate');

        $this->assertStringContainsString('Real Guest', $recentEntries);
        $this->assertStringNotContainsString('Only A Candidate', $recentEntries,
            'a pure candidate should not appear in Recent Entries either');
    }

    // ── Visit deletion has no recovery path ──────────────────────────────

    public function test_deleting_a_visit_entry_is_permanent_with_no_recycle_bin(): void
    {
        $admin  = $this->admin();
        $client = Client::create(['name' => 'Has A Visit', 'user_id' => $admin->id, 'intake_at' => now()]);
        $visit  = Visit::create([
            'client_id' => $client->id, 'visit_date' => today(),
            'status' => Visit::CHECKED_IN, 'check_in_at' => now(),
        ]);

        $this->actingAs($admin)->delete(route('clients.visits.destroy', [$client, $visit]));

        // Documents current behaviour: unlike clients/employees/id_cards,
        // `visits` has no deleted_at column, so this is a genuine hard
        // delete with no Recycle Bin recovery. If this ever changes to a
        // soft delete, this test should start failing and can be updated.
        $this->assertNull(Visit::find($visit->id));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('visits', 'deleted_at'));
    }
}
