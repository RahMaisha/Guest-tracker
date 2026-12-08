<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Employee;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The interview channel: candidates arrive as ordinary visits, tagged so the
 * recruitment traffic can be counted, listed and searched on its own.
 */
class InterviewChannelTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function candidate(string $name, string $role, $date = null): Visit
    {
        $client = Client::create(['name' => $name, 'user_id' => $this->user->id, 'intake_at' => now()]);

        return Visit::create([
            'client_id'      => $client->id,
            'visit_date'     => $date ?? today(),
            'status'         => Visit::CHECKED_IN,
            'check_in_at'    => now(),
            'visit_type'     => Visit::TYPE_INTERVIEW,
            'interview_role' => $role,
        ]);
    }

    // ── Logging ─────────────────────────────────────────────────────────

    public function test_reception_logs_a_candidate_from_the_normal_visit_form(): void
    {
        $client = Client::create(['name' => 'Ayesha Rahman', 'user_id' => $this->user->id, 'intake_at' => now()]);

        $this->actingAs($this->user)->post(route('clients.visits.store', $client), [
            'visit_type'     => Visit::TYPE_INTERVIEW,
            'interview_role' => 'Sales Executive',
        ])->assertRedirect();

        $visit = Visit::where('client_id', $client->id)->firstOrFail();
        $this->assertTrue($visit->isInterview());
        $this->assertSame('Sales Executive', $visit->interview_role);

        // Same desk, same flow: still checked in and on the Attendance board.
        $this->assertNotNull($visit->check_in_at);
        $this->actingAs($this->user)->get(route('visits.index'))
            ->assertOk()->assertSee('Ayesha Rahman')->assertSee('Interview');
    }

    public function test_an_ordinary_visit_is_still_guest_traffic(): void
    {
        $client = Client::create(['name' => 'Plain Guest', 'user_id' => $this->user->id, 'intake_at' => now()]);

        $this->actingAs($this->user)->post(route('clients.visits.store', $client), []);

        $visit = Visit::where('client_id', $client->id)->firstOrFail();
        $this->assertSame(Visit::TYPE_GUEST, $visit->visit_type);
        $this->assertNull($visit->interview_role);
        $this->assertFalse($visit->isInterview());
    }

    public function test_a_role_is_not_kept_on_a_visit_that_is_not_an_interview(): void
    {
        $client = Client::create(['name' => 'Not A Candidate', 'user_id' => $this->user->id, 'intake_at' => now()]);

        $this->actingAs($this->user)->post(route('clients.visits.store', $client), [
            'interview_role' => 'Sales Executive', // stale field, box unticked
        ]);

        $this->assertNull(Visit::where('client_id', $client->id)->first()->interview_role);
    }

    // ── The channel screen ──────────────────────────────────────────────

    public function test_the_dashboard_counts_candidates_by_period(): void
    {
        $this->candidate('Today One', 'Accountant');
        $this->candidate('Today Two', 'Accountant');
        $this->candidate('Old One', 'Driver', today()->subMonths(2));

        $html = $this->actingAs($this->user)->get(route('interviews.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Candidates today', $html);
        $this->assertStringContainsString('Roles this month', $html);
        $this->assertStringContainsString('Today One', $html);
    }

    public function test_candidates_are_counted_per_role(): void
    {
        $this->candidate('A', 'Accountant');
        $this->candidate('B', 'Accountant');
        $this->candidate('C', 'Driver');

        $this->actingAs($this->user)->get(route('interviews.index', ['period' => 'all']))
            ->assertOk()
            ->assertSee('Candidates by role')
            ->assertSee('2 candidates')
            ->assertSee('1 candidate');
    }

    public function test_the_list_can_be_filtered_to_one_role(): void
    {
        $this->candidate('Accountant Person', 'Accountant');
        $this->candidate('Driver Person', 'Driver');

        $this->actingAs($this->user)
            ->get(route('interviews.index', ['period' => 'all', 'role' => 'Driver']))
            ->assertOk()
            ->assertSee('Driver Person')
            ->assertDontSee('Accountant Person');
    }

    public function test_the_list_is_searchable_by_name_phone_and_role(): void
    {
        $v = $this->candidate('Kamrul Islam', 'Site Engineer');
        $v->client->update(['phone' => '01755556666']);
        $this->candidate('Someone Else', 'Receptionist');

        foreach (['Kamrul', '01755556666', 'Site Engineer'] as $term) {
            $this->actingAs($this->user)
                ->get(route('interviews.index', ['period' => 'all', 'search' => $term]))
                ->assertOk()
                ->assertSee('Kamrul Islam')
                ->assertDontSee('Someone Else');
        }
    }

    public function test_the_channel_only_shows_interviews(): void
    {
        $this->candidate('Real Candidate', 'Accountant');

        $guest = Client::create(['name' => 'Ordinary Guest', 'user_id' => $this->user->id, 'intake_at' => now()]);
        Visit::create(['client_id' => $guest->id, 'visit_date' => today(), 'status' => Visit::CHECKED_IN]);

        $this->actingAs($this->user)->get(route('interviews.index', ['period' => 'all']))
            ->assertOk()
            ->assertSee('Real Candidate')
            ->assertDontSee('Ordinary Guest');
    }

    // ── Separation from guest traffic ───────────────────────────────────

    public function test_interview_rounds_do_not_make_someone_a_regular(): void
    {
        [$threshold] = Client::regularThreshold();

        $client = Client::create(['name' => 'Repeat Candidate', 'user_id' => $this->user->id, 'intake_at' => now()]);

        // More interview rounds than the regulars threshold.
        for ($i = 0; $i < $threshold + 1; $i++) {
            Visit::create([
                'client_id' => $client->id, 'visit_date' => today()->subDays($i),
                'visit_type' => Visit::TYPE_INTERVIEW, 'interview_role' => 'Accountant',
            ]);
        }

        $this->assertFalse($client->fresh()->isAutoRegular(),
            'recruitment rounds are not returning-guest visits');
        $this->assertSame(0, $client->fresh()->recentVisitCount());

        $this->actingAs($this->user)->get(route('regulars.index'))
            ->assertOk()->assertDontSee('Repeat Candidate');
    }

    public function test_a_candidate_still_appears_in_the_building(): void
    {
        // Safety: whoever is on site must be on the attendance count, whatever
        // brought them in.
        $this->candidate('On Site Candidate', 'Driver');

        $this->actingAs($this->user)->get(route('visits.index'))
            ->assertOk()
            ->assertSee('On Site Candidate')
            ->assertSee('In building');
    }

    public function test_the_channel_is_reachable_from_the_sidebar(): void
    {
        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('interviews.index'));
    }

    public function test_front_desk_staff_can_use_the_channel(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $this->candidate('Visible To Staff', 'Accountant');

        $this->actingAs($staff)->get(route('interviews.index'))
            ->assertOk()->assertSee('Visible To Staff');
    }

    public function test_the_role_is_shown_on_the_guest_record(): void
    {
        $visit = $this->candidate('Recorded Candidate', 'Legal Executive');

        $this->actingAs($this->user)->get(route('clients.show', $visit->client))
            ->assertOk()
            ->assertSee('Legal Executive');
    }

    // ── Logging from the channel itself ─────────────────────────────────

    public function test_the_channel_offers_a_log_candidate_action(): void
    {
        $this->actingAs($this->user)->get(route('interviews.index'))
            ->assertOk()
            ->assertSee('Log Candidate')
            ->assertSee(route('interviews.create'));
    }

    public function test_the_form_creates_the_candidate_and_the_interview_together(): void
    {
        $this->actingAs($this->user)->get(route('interviews.create'))->assertOk();

        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name'           => 'Nusrat Jahan',
            'phone'          => '01733334444',
            'interview_role' => 'Accountant',
        ])->assertRedirect(route('interviews.index'));

        $client = Client::where('name', 'Nusrat Jahan')->firstOrFail();
        $visit  = Visit::where('client_id', $client->id)->firstOrFail();

        $this->assertTrue($visit->isInterview());
        $this->assertSame('Accountant', $visit->interview_role);
        $this->assertSame(Visit::CHECKED_IN, $visit->status, 'logged today means at the desk now');
        $this->assertNotNull($visit->check_in_at);

        $this->actingAs($this->user)->get(route('interviews.index'))
            ->assertOk()->assertSee('Nusrat Jahan')->assertSee('Accountant');
    }

    public function test_name_and_role_are_required(): void
    {
        $this->actingAs($this->user)->post(route('interviews.store'), [])
            ->assertSessionHasErrors(['name', 'interview_role']);

        $this->assertSame(0, Visit::count());
    }

    public function test_a_returning_candidate_reuses_their_record(): void
    {
        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'Second Round', 'phone' => '01799998888', 'interview_role' => 'Driver',
        ]);

        // A real second round is another day, not another click.
        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'Second Round', 'phone' => '01799998888', 'interview_role' => 'Driver',
            'visit_date' => today()->addDays(3)->toDateString(),
        ]);

        $this->assertSame(1, Client::where('name', 'Second Round')->count(),
            'a second round must not create a second guest record');
        $this->assertSame(2, Visit::interviews()->count(), 'but it is a second interview');
    }

    public function test_a_double_click_on_the_form_does_not_log_two_interviews(): void
    {
        foreach ([1, 2] as $ignored) {
            $this->actingAs($this->user)->post(route('interviews.store'), [
                'name' => 'Double Click', 'phone' => '01744445555', 'interview_role' => 'Driver',
            ]);
        }

        $this->assertSame(1, Visit::interviews()->count());
        $this->assertSame(1, Client::count());
    }

    public function test_a_double_click_with_no_phone_does_not_duplicate_the_candidate(): void
    {
        // Phone is optional on this form. The guard used to run on the
        // resolved client's own visits — but a phoneless candidate gets a
        // brand-new Client every time (nothing to match them against), so
        // that client's visits were always empty and the check never fired.
        // Every double click for a phoneless candidate silently created a
        // second guest record and a second interview.
        foreach ([1, 2] as $ignored) {
            $this->actingAs($this->user)->post(route('interviews.store'), [
                'name' => 'No Phone Candidate', 'interview_role' => 'Driver',
            ]);
        }

        $this->assertSame(1, Client::where('name', 'No Phone Candidate')->count(),
            'EXPECTED FAILURE IF FIXED: a second guest record was created');
        $this->assertSame(1, Visit::interviews()->count());
    }

    public function test_matching_by_name_is_case_and_whitespace_insensitive(): void
    {
        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'Rahim Uddin', 'interview_role' => 'Driver',
        ]);
        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => '  rahim uddin  ', 'interview_role' => 'Driver',
        ]);

        $this->assertSame(1, Client::count());
        $this->assertSame(1, Visit::interviews()->count());
    }

    public function test_a_genuine_second_role_the_same_day_is_still_allowed_without_a_phone(): void
    {
        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'Two Roles No Phone', 'interview_role' => 'Driver',
        ]);
        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'Two Roles No Phone', 'interview_role' => 'Security Guard',
        ]);

        // Same name is not, by itself, proof of a double click once the role
        // genuinely differs.
        $this->assertSame(2, Client::where('name', 'Two Roles No Phone')->count(),
            'without a phone there is no way to tell these apart, so each gets its own record');
        $this->assertSame(2, Visit::interviews()->count());
    }

    public function test_a_short_phone_never_files_the_visit_under_a_stranger(): void
    {
        // A four-digit extension used to substring-match a real mobile.
        $stranger = Client::create([
            'name' => 'Unrelated Person', 'phone' => '01712345678',
            'user_id' => $this->user->id, 'intake_at' => now(),
        ]);

        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'New Candidate', 'phone' => '1234', 'interview_role' => 'Driver',
        ]);

        $candidate = Client::where('name', 'New Candidate')->first();
        $this->assertNotNull($candidate, 'a record of their own');
        $this->assertSame(0, $stranger->visits()->count(), 'nothing filed against the stranger');
        $this->assertSame($candidate->id, Visit::interviews()->firstOrFail()->client_id);
    }

    public function test_a_shared_office_line_is_not_guessed_at(): void
    {
        // Two people on one number: picking either would be a coin flip.
        Client::create(['name' => 'Desk A', 'phone' => '02955501234', 'user_id' => $this->user->id, 'intake_at' => now()]);
        Client::create(['name' => 'Desk B', 'phone' => '02955501234', 'user_id' => $this->user->id, 'intake_at' => now()]);

        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'Shared Line Candidate', 'phone' => '02955501234', 'interview_role' => 'Driver',
        ]);

        $candidate = Client::where('name', 'Shared Line Candidate')->first();
        $this->assertNotNull($candidate, 'gets their own record rather than being merged into one of them');
        $this->assertSame($candidate->id, Visit::interviews()->firstOrFail()->client_id);
    }

    public function test_a_role_is_required_once_the_interview_box_is_ticked(): void
    {
        $client = Client::create(['name' => 'No Role Given', 'user_id' => $this->user->id, 'intake_at' => now()]);

        $this->actingAs($this->user)->post(route('clients.visits.store', $client), [
            'visit_type' => Visit::TYPE_INTERVIEW,
        ])->assertSessionHasErrors('interview_role');

        $this->assertSame(0, Visit::count());
    }

    public function test_the_role_breakdown_follows_the_selected_period(): void
    {
        $this->candidate('Recent', 'Current Role');

        $old = Client::create(['name' => 'Historic', 'user_id' => $this->user->id, 'intake_at' => now()]);
        Visit::create([
            'client_id' => $old->id, 'visit_date' => today()->subMonths(6),
            'visit_type' => Visit::TYPE_INTERVIEW, 'interview_role' => 'Ancient Role',
        ]);

        // This month: only the recent role.
        $this->actingAs($this->user)->get(route('interviews.index', ['period' => 'month']))
            ->assertOk()->assertSee('Current Role')->assertDontSee('Ancient Role');

        // All time: both.
        $this->actingAs($this->user)->get(route('interviews.index', ['period' => 'all']))
            ->assertOk()->assertSee('Current Role')->assertSee('Ancient Role');
    }

    public function test_candidates_are_not_counted_as_guests_on_the_dashboard(): void
    {
        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'Only A Candidate', 'phone' => '01700112233', 'interview_role' => 'Driver',
        ]);
        Client::create(['name' => 'A Real Guest', 'user_id' => $this->user->id, 'intake_at' => now()]);

        $this->assertSame(2, Client::count(), 'both are on file');

        // But the guest count on the dashboard is 1.
        $html = $this->actingAs($this->user)->get(route('dashboard'))->getContent();
        $body = substr($html, strpos($html, 'class="page-body"'));
        $this->assertMatchesRegularExpression(
            '/<div class="stat-value">1<\/div>\s*<div class="stat-label">Total Guests/',
            $body,
            'a candidate is not a guest'
        );
    }

    public function test_a_future_dated_interview_is_expected_not_checked_in(): void
    {
        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'Booked In', 'interview_role' => 'Manager',
            'visit_date' => today()->addDays(2)->toDateString(),
        ]);

        $visit = Visit::interviews()->firstOrFail();
        $this->assertSame(Visit::APPROVED, $visit->status);
        $this->assertNull($visit->check_in_at, 'not in the building yet');
    }

    public function test_logging_a_watchlisted_person_warns(): void
    {
        $flagged = Client::create([
            'name' => 'Flagged Applicant', 'phone' => '01700001111',
            'user_id' => $this->user->id, 'intake_at' => now(),
        ]);
        $this->actingAs($this->user)->post(route('blacklist.flag', $flagged), ['reason' => 'Prior incident']);

        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'Flagged Applicant', 'phone' => '01700001111', 'interview_role' => 'Driver',
        ])->assertSessionHas('error');

        $this->assertSame(1, Client::where('name', 'Flagged Applicant')->count());
    }

    public function test_a_badge_can_be_handed_over_on_the_same_form(): void
    {
        $card = \App\Models\IdCard::create(['card_number' => '012']);

        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'Badged Candidate', 'interview_role' => 'Engineer',
            'id_card_id' => $card->id,
        ])->assertRedirect();

        $visit = Visit::interviews()->firstOrFail();
        $this->assertNotNull($visit->currentCardIssue, 'the badge went out with them');
        $this->assertSame('012', $visit->currentCardIssue->idCard->card_number);
    }

    public function test_an_interviewer_can_be_attached(): void
    {
        $host = Employee::create(['name' => 'Hiring Manager', 'is_active' => true]);

        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'With Interviewer', 'interview_role' => 'Analyst',
            'host_id' => $host->id, 'visiting_person' => 'Hiring Manager',
        ]);

        $visit = Visit::interviews()->firstOrFail();
        $this->assertSame($host->id, $visit->host_id);

        $this->actingAs($this->user)->get(route('interviews.index'))
            ->assertOk()->assertSee('Hiring Manager');
    }
}
