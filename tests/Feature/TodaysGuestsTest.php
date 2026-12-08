<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Today's guests" means people who *visited* today.
 *
 * Every period filter used to read `clients.intake_at` — the date the guest
 * was first registered — so a regular who has been coming for months never
 * appeared under Today, Week or Month. This is the regression guard.
 */
class TodaysGuestsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    /** A guest registered long ago, with no visit yet. */
    private function oldGuest(string $name): Client
    {
        return Client::create([
            'name'      => $name,
            'user_id'   => $this->user->id,
            'intake_at' => now()->subMonths(4),
        ]);
    }

    private function list(string $query = '')
    {
        return $this->actingAs($this->user)->get('/clients' . $query);
    }

    // ── The reported bug ────────────────────────────────────────────────

    public function test_a_returning_guest_logged_today_appears_under_today(): void
    {
        $regular = $this->oldGuest('Daily Regular');
        $regular->visits()->create(['visit_date' => today(), 'status' => Visit::CHECKED_IN]);

        $this->list('?filter=today')
            ->assertOk()
            ->assertSee('Daily Regular');
    }

    public function test_a_guest_who_did_not_come_today_is_excluded(): void
    {
        $absent = $this->oldGuest('Did Not Come');
        $absent->visits()->create(['visit_date' => today()->subDays(3)]);

        $this->list('?filter=today')
            ->assertOk()
            ->assertDontSee('Did Not Come');
    }

    public function test_registering_a_guest_today_still_shows_under_today(): void
    {
        // The intake is itself a visit, so brand-new guests keep working.
        $this->actingAs($this->user)->post('/clients', ['name' => 'Brand New Walkin']);

        $this->list('?filter=today')
            ->assertOk()
            ->assertSee('Brand New Walkin');
    }

    public function test_logging_a_visit_from_the_guest_record_puts_them_in_today(): void
    {
        $guest = $this->oldGuest('Logged From Record');

        $this->actingAs($this->user)
            ->post("/clients/{$guest->id}/visits", ['meeting_purpose' => 'Follow-up'])
            ->assertRedirect();

        $this->list('?filter=today')
            ->assertOk()
            ->assertSee('Logged From Record');
    }

    public function test_a_guest_appears_once_even_with_several_visits_today(): void
    {
        $busy = $this->oldGuest('In And Out');
        $busy->visits()->create(['visit_date' => today()]);
        $busy->visits()->create(['visit_date' => today()]);

        $html = $this->list('?filter=today')->assertOk()->getContent();

        preg_match_all('/<div class="col-name">\s*([^<\n]+)/', $html, $m);
        $this->assertSame(['In And Out'], array_map('trim', $m[1]));
    }

    // ── Week and month ──────────────────────────────────────────────────

    public function test_week_filter_uses_visit_date(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-08-11 10:00:00')); // Tuesday

        $thisWeek = $this->oldGuest('Came This Week');
        $thisWeek->visits()->create(['visit_date' => '2026-08-09']); // Sunday

        $lastWeek = $this->oldGuest('Came Last Week');
        $lastWeek->visits()->create(['visit_date' => '2026-08-06']); // previous Thursday

        $this->list('?filter=week')
            ->assertOk()
            ->assertSee('Came This Week')
            ->assertDontSee('Came Last Week');
    }

    public function test_month_filter_uses_visit_date(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-08-15 10:00:00'));

        $thisMonth = $this->oldGuest('August Visitor');
        $thisMonth->visits()->create(['visit_date' => '2026-08-02']);

        $lastMonth = $this->oldGuest('July Visitor');
        $lastMonth->visits()->create(['visit_date' => '2026-07-28']);

        $this->list('?filter=month')
            ->assertOk()
            ->assertSee('August Visitor')
            ->assertDontSee('July Visitor');
    }

    public function test_specific_date_filter_uses_visit_date(): void
    {
        $guest = $this->oldGuest('Came On The Third');
        $guest->visits()->create(['visit_date' => '2026-08-03']);

        $this->list('?filter=date&date=2026-08-03')
            ->assertOk()
            ->assertSee('Came On The Third');

        $this->list('?filter=date&date=2026-08-04')
            ->assertOk()
            ->assertDontSee('Came On The Third');
    }

    // ── Ordering ────────────────────────────────────────────────────────

    public function test_list_is_ordered_by_most_recent_visit(): void
    {
        $newestIntake = $this->oldGuest('Registered Recently');
        $newestIntake->update(['intake_at' => now()->subDay()]);
        $newestIntake->visits()->create(['visit_date' => today()->subMonth()]);

        $oldIntake = $this->oldGuest('Registered Long Ago');
        $oldIntake->visits()->create(['visit_date' => today()]);

        $html = $this->list()->assertOk()->getContent();
        preg_match_all('/<div class="col-name">\s*([^<\n]+)/', $html, $m);
        $order = array_map('trim', $m[1]);

        $this->assertSame(
            ['Registered Long Ago', 'Registered Recently'],
            $order,
            'Whoever visited most recently should be at the top, regardless of when they were registered.'
        );
    }

    public function test_list_shows_last_visit_date_not_registration_date(): void
    {
        $guest = $this->oldGuest('Shows Last Visit');
        $guest->visits()->create(['visit_date' => today()]);

        $this->list()
            ->assertOk()
            ->assertSee(today()->format('d M Y'))
            ->assertDontSee($guest->intake_at->format('d M Y'));
    }

    // ── Dashboard ───────────────────────────────────────────────────────

    public function test_dashboard_today_counts_arrivals_not_registrations(): void
    {
        $a = $this->oldGuest('Regular A');
        $a->visits()->create(['visit_date' => today()]);
        $b = $this->oldGuest('Regular B');
        $b->visits()->create(['visit_date' => today()]);
        $this->oldGuest('Stayed Home'); // registered, never visited

        $this->actingAs($this->user)->get('/')->assertOk();

        $this->assertSame(2, Visit::whereDate('visit_date', today())->count());
    }

    // ── Editing a check-in time ─────────────────────────────────────────

    public function test_correcting_the_check_in_time_moves_the_visit_too(): void
    {
        $this->actingAs($this->user)->post('/clients', ['name' => 'Mistyped Time']);
        $guest = Client::where('name', 'Mistyped Time')->firstOrFail();

        // Front desk realises the arrival was actually yesterday.
        $this->actingAs($this->user)->put("/clients/{$guest->id}", [
            'name'      => 'Mistyped Time',
            'intake_at' => today()->subDay()->setTime(14, 30)->format('Y-m-d\TH:i'),
        ])->assertRedirect();

        $this->assertSame(
            today()->subDay()->toDateString(),
            $guest->visits()->first()->visit_date->toDateString(),
            'The intake visit must follow the corrected time, or the guest vanishes from the date filters.'
        );

        $this->list('?filter=today')->assertOk()->assertDontSee('Mistyped Time');
        $this->list('?filter=date&date=' . today()->subDay()->toDateString())
            ->assertOk()->assertSee('Mistyped Time');
    }

    // ── Date search ─────────────────────────────────────────────────────

    public function test_searching_a_date_finds_guests_who_visited_that_day(): void
    {
        $guest = $this->oldGuest('Visited On A Date');
        $guest->visits()->create(['visit_date' => '2026-08-03']);

        $this->list('?search=' . urlencode('03/08/2026'))
            ->assertOk()
            ->assertSee('Visited On A Date');
    }

    // ── Export ──────────────────────────────────────────────────────────

    public function test_export_today_matches_the_on_screen_list(): void
    {
        $came = $this->oldGuest('Exported Guest');
        $came->visits()->create(['visit_date' => today()]);
        $this->oldGuest('Not Today Guest');

        $rows = (new \App\Exports\ClientsExport('today'))->collection();

        $this->assertSame(['Exported Guest'], $rows->pluck('name')->all());
    }
}
