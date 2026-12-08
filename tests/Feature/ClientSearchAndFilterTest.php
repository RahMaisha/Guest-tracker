<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the two defects reported from the front desk:
 * the Today/Week filter not working, and search being weak/broken.
 */
class ClientSearchAndFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'role'      => 'admin',
            'is_active' => true,
        ]);
    }

    /**
     * A client plus the intake visit that always accompanies one in
     * production. Creating a client with no visit rows models a state the
     * app never produces, and hid the "Today shows no returning guests" bug.
     */
    private function makeClient(array $attrs = []): Client
    {
        $client = Client::create(array_merge([
            'name'      => 'Test Guest',
            'user_id'   => $this->user->id,
            'intake_at' => now(),
        ], $attrs));

        $client->visits()->create([
            'visit_date'    => $client->intake_at->toDateString(),
            'check_in_at'   => $client->intake_at,
            'status'        => \App\Models\Visit::COMPLETED,
            'host_name_raw' => $client->visiting_person,
            'purpose'       => $client->meeting_purpose,
        ]);

        return $client;
    }

    private function search(string $term)
    {
        return $this->actingAs($this->user)->get('/clients?search=' . urlencode($term));
    }

    // ── Search ──────────────────────────────────────────────────────────

    public function test_multi_word_search_matches_across_columns(): void
    {
        $this->makeClient(['name' => 'Rahim', 'organization' => 'Ahmed Traders']);
        $this->makeClient(['name' => 'Karim', 'organization' => 'Beta Corp']);

        // The old single-blob LIKE '%Rahim Ahmed%' matched nothing here.
        $this->search('Rahim Ahmed')
            ->assertOk()
            ->assertSee('Rahim')
            ->assertDontSee('Karim');
    }

    public function test_phone_search_matches_across_formats(): void
    {
        $this->makeClient(['name' => 'Formatted Guest', 'phone' => '01712-345678']);

        foreach (['+8801712345678', '8801712345678', '01712345678', '01712 345678'] as $variant) {
            $this->search($variant)
                ->assertOk()
                ->assertSee('Formatted Guest', false);
        }
    }

    public function test_phone_index_is_maintained_on_save(): void
    {
        $c = $this->makeClient(['phone' => '+880 1712 345678', 'client_mobile' => '01999888777']);

        $this->assertStringContainsString('1712345678', $c->fresh()->phone_index);
        $this->assertStringContainsString('1999888777', $c->fresh()->phone_index);

        $c->update(['phone' => '01555000111']);
        $this->assertStringContainsString('1555000111', $c->fresh()->phone_index);
    }

    public function test_plain_name_search_does_not_leak_todays_records(): void
    {
        $this->makeClient(['name' => 'Searchable Person', 'intake_at' => now()->subMonths(2)]);
        $this->makeClient(['name' => 'Unrelated Walkin', 'intake_at' => now()]);

        $this->search('Searchable')
            ->assertOk()
            ->assertSee('Searchable Person')
            ->assertDontSee('Unrelated Walkin');
    }

    public function test_search_reaches_into_the_visit_log(): void
    {
        $c = $this->makeClient(['name' => 'Historic Guest']);
        $c->visits()->create([
            'visit_date' => today()->subDays(10),
            'purpose'    => 'Plot handover discussion',
        ]);

        $this->search('handover')
            ->assertOk()
            ->assertSee('Historic Guest');
    }

    public function test_date_shaped_search_uses_day_month_year_order(): void
    {
        $this->makeClient(['name' => 'August Guest', 'intake_at' => '2026-08-04 11:00:00']);
        $this->makeClient(['name' => 'April Guest',  'intake_at' => '2026-04-08 11:00:00']);

        // 04/08/2026 must mean 4 August, not 8 April.
        $this->search('04/08/2026')
            ->assertOk()
            ->assertSee('August Guest')
            ->assertDontSee('April Guest');
    }

    public function test_bare_year_is_not_treated_as_a_date(): void
    {
        $this->makeClient(['name' => 'Today Guest', 'intake_at' => now()]);

        // Carbon::parse('2026') used to resolve to today and drag this in.
        $this->search('2026')
            ->assertOk()
            ->assertDontSee('Today Guest');
    }

    public function test_name_matches_rank_above_incidental_mentions(): void
    {
        // Logged today, only mentions "Rahim" inside a note.
        $this->makeClient([
            'name'          => 'Zulfiqar Trading',
            'meeting_notes' => 'Referred to us by Rahim from the bank',
            'intake_at'     => now(),
        ]);
        // The actual person, logged months ago.
        $this->makeClient(['name' => 'Rahim', 'intake_at' => now()->subMonths(3)]);
        $this->makeClient(['name' => 'Rahim Uddin Chowdhury', 'intake_at' => now()->subMonths(4)]);

        $html = $this->search('Rahim')->assertOk()->getContent();

        // Read the actual row order out of the results table.
        preg_match_all('/<div class="col-name">\s*([^<\n]+)/', $html, $m);
        $order = array_map('trim', $m[1]);

        $this->assertSame(
            ['Rahim', 'Rahim Uddin Chowdhury', 'Zulfiqar Trading'],
            $order,
            'Exact name first, then starts-with, then the incidental note mention.'
        );
    }

    public function test_list_shows_repeat_visit_count(): void
    {
        // makeClient() supplies the intake visit; two returns on top of it.
        $c = $this->makeClient(['name' => 'Frequent Caller']);
        $c->visits()->create(['visit_date' => today()->subDays(3)]);
        $c->visits()->create(['visit_date' => today()->subDays(1)]);

        $this->search('Frequent')->assertOk()->assertSee('3×');
    }

    public function test_a_first_time_guest_gets_no_repeat_badge(): void
    {
        // Just the intake visit — one arrival, so no repeat badge.
        $this->makeClient(['name' => 'First Timer']);

        $this->search('First Timer')->assertOk()->assertDontSee('1×');
    }

    // ── "Visitor" (no host) ─────────────────────────────────────────────

    public function test_visit_with_no_host_is_labelled_visitor(): void
    {
        $c = $this->makeClient(['name' => 'Casual Dropin']);

        $this->actingAs($this->user)
            ->post("/clients/{$c->id}/visits", ['visit_date' => today()->toDateString()])
            ->assertRedirect();

        $this->assertSame('Visitor', $c->visits()->first()->purpose);
    }

    public function test_stated_purpose_is_never_overwritten(): void
    {
        $c = $this->makeClient(['name' => 'Purposeful Guest']);

        $this->actingAs($this->user)->post("/clients/{$c->id}/visits", [
            'meeting_purpose' => 'Handover documents',
        ])->assertRedirect();

        $this->assertSame('Handover documents', $c->visits()->first()->purpose);
    }

    public function test_visit_with_a_host_but_no_purpose_is_left_alone(): void
    {
        $c = $this->makeClient(['name' => 'Hosted Guest']);

        $this->actingAs($this->user)->post("/clients/{$c->id}/visits", [
            'visiting_person' => 'Alex Carter — CEO',
        ])->assertRedirect();

        // They came to meet someone, so this is not a plain visitor.
        $this->assertNull($c->visits()->first()->purpose);
    }

    public function test_new_intake_with_no_host_is_labelled_visitor(): void
    {
        $this->actingAs($this->user)->post('/clients', ['name' => 'Nobody To Meet'])
            ->assertRedirect();

        $this->assertSame('Visitor', Client::where('name', 'Nobody To Meet')->first()->meeting_purpose);
    }

    // ── Visit log placement ─────────────────────────────────────────────

    public function test_visit_log_renders_above_the_detail_cards(): void
    {
        $c = $this->makeClient(['name' => 'Returning Guest']);
        $c->visits()->create(['visit_date' => today(), 'purpose' => 'Second call']);

        $html = $this->actingAs($this->user)->get("/clients/{$c->id}")->assertOk()->getContent();

        $this->assertLessThan(
            strpos($html, 'Contact Details'),
            strpos($html, 'Visit History'),
            'The visit log should sit above the detail cards for one-click access.'
        );
    }

    public function test_show_page_has_a_one_click_log_visit_action(): void
    {
        $c = $this->makeClient(['name' => 'Quick Log Guest']);

        $this->actingAs($this->user)->get("/clients/{$c->id}")
            ->assertOk()
            ->assertSee('Log Visit')
            ->assertSee('Just visiting — no one in particular to meet', false);
    }

    // ── Filters ─────────────────────────────────────────────────────────

    public function test_today_filter_returns_todays_intake(): void
    {
        $this->makeClient(['name' => 'Came Today',     'intake_at' => now()]);
        $this->makeClient(['name' => 'Came Yesterday', 'intake_at' => now()->subDay()]);

        $this->actingAs($this->user)->get('/clients?filter=today')
            ->assertOk()
            ->assertSee('Came Today')
            ->assertDontSee('Came Yesterday');
    }

    public function test_early_morning_intake_still_counts_as_today(): void
    {
        // Under the old UTC config a 02:00 local entry was stamped to the
        // previous UTC day and vanished from the Today filter.
        $this->travelTo(now()->startOfDay()->addHours(9));

        $this->makeClient(['name' => 'Early Bird', 'intake_at' => now()->startOfDay()->addHours(2)]);

        $this->actingAs($this->user)->get('/clients?filter=today')
            ->assertOk()
            ->assertSee('Early Bird');
    }

    public function test_week_filter_runs_saturday_to_friday(): void
    {
        // Freeze on the Saturday that opens the week. Carbon's Monday default
        // pushed this day into the *previous* week, hiding everything logged
        // on the first two days.
        $this->travelTo(\Carbon\Carbon::parse('2026-08-08 10:00:00')); // Saturday

        $this->makeClient(['name' => 'Saturday Guest', 'intake_at' => \Carbon\Carbon::parse('2026-08-08 09:00:00')]);
        $this->makeClient(['name' => 'Friday Guest',   'intake_at' => \Carbon\Carbon::parse('2026-08-07 09:00:00')]);

        $this->actingAs($this->user)->get('/clients?filter=week')
            ->assertOk()
            ->assertSee('Saturday Guest')      // first day of this week
            ->assertDontSee('Friday Guest');   // last day of the previous week
    }

    public function test_week_filter_spans_the_full_saturday_to_friday_range(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-08-11 10:00:00')); // Tuesday

        $this->makeClient(['name' => 'Week Open Guest',  'intake_at' => \Carbon\Carbon::parse('2026-08-08 09:00:00')]); // Sat
        $this->makeClient(['name' => 'Week Close Guest', 'intake_at' => \Carbon\Carbon::parse('2026-08-14 21:00:00')]); // Fri
        $this->makeClient(['name' => 'Next Week Guest',  'intake_at' => \Carbon\Carbon::parse('2026-08-15 09:00:00')]); // next Sat

        $this->actingAs($this->user)->get('/clients?filter=week')
            ->assertOk()
            ->assertSee('Week Open Guest')
            ->assertSee('Week Close Guest')
            ->assertDontSee('Next Week Guest');
    }

    public function test_all_filter_combinations_render(): void
    {
        $this->makeClient(['name' => 'Smoke Guest', 'phone' => '01712345678']);

        $urls = [
            '/', '/clients',
            '/clients?filter=today', '/clients?filter=week', '/clients?filter=month',
            '/clients?filter=date&date=2026-08-04',
            '/clients?followup=overdue', '/clients?followup=today',
            '/clients?followup=week', '/clients?followup=completed',
            '/clients?filter=week&followup=overdue&search=Smoke',
        ];

        foreach ($urls as $url) {
            $this->actingAs($this->user)->get($url)->assertOk();
        }
    }

    // ── Automatic check-in stamping ─────────────────────────────────────

    public function test_check_in_is_stamped_at_save_not_at_page_load(): void
    {
        // Front desk opens New Entry...
        $this->travelTo(\Carbon\Carbon::parse('2026-08-04 10:00:00'));
        $this->actingAs($this->user)->get('/clients/create')->assertOk();

        // ...and saves six minutes later, after typing the guest's details.
        $this->travelTo(\Carbon\Carbon::parse('2026-08-04 10:06:00'));
        $this->actingAs($this->user)->post('/clients', ['name' => 'Walk In Guest'])
            ->assertRedirect();

        $c = Client::where('name', 'Walk In Guest')->firstOrFail();
        $this->assertSame('2026-08-04 10:06:00', $c->intake_at->format('Y-m-d H:i:s'));
    }

    public function test_create_form_does_not_submit_a_page_load_timestamp(): void
    {
        $html = $this->actingAs($this->user)->get('/clients/create')->assertOk()->getContent();

        // The datetime input must render disabled, so the browser omits it
        // entirely and the server is free to stamp the real save time.
        $this->assertMatchesRegularExpression(
            '/<input[^>]*id="intakeAt"[^>]*\sdisabled/s',
            $html,
            'The check-in input should be disabled by default so no stale page-load time is posted.'
        );
        $this->assertStringContainsString('Recorded automatically on save', $html);
    }

    public function test_stale_page_load_time_is_not_trusted(): void
    {
        // The New Entry tab was left open overnight.
        $this->travelTo(\Carbon\Carbon::parse('2026-08-05 09:30:00'));

        $this->actingAs($this->user)->post('/clients', ['name' => 'Next Morning Guest'])
            ->assertRedirect();

        $c = Client::where('name', 'Next Morning Guest')->firstOrFail();
        $this->assertSame('2026-08-05', $c->intake_at->toDateString());

        // And it lands in Today, which is the whole point.
        $this->actingAs($this->user)->get('/clients?filter=today')
            ->assertOk()
            ->assertSee('Next Morning Guest');
    }

    public function test_manual_check_in_override_is_still_honoured(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-08-04 16:00:00'));

        $this->actingAs($this->user)->post('/clients', [
            'name'      => 'Late Logged Guest',
            'intake_at' => '2026-08-04T09:15',
        ])->assertRedirect();

        $c = Client::where('name', 'Late Logged Guest')->firstOrFail();
        $this->assertSame('2026-08-04 09:15:00', $c->intake_at->format('Y-m-d H:i:s'));
    }

    public function test_visit_date_defaults_to_today_when_omitted(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-08-04 14:00:00'));
        $c = $this->makeClient(['name' => 'Repeat Guest']);

        $this->actingAs($this->user)
            ->post("/clients/{$c->id}/visits", ['meeting_purpose' => 'Quick follow-up'])
            ->assertRedirect();

        $this->assertSame('2026-08-04', $c->visits()->first()->visit_date->toDateString());
    }

    public function test_visit_form_does_not_submit_a_page_load_date(): void
    {
        $c = $this->makeClient(['name' => 'Modal Guest']);

        $html = $this->actingAs($this->user)->get("/clients/{$c->id}")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*id="visitDateInput"[^>]*\sdisabled/s', $html);
    }

    public function test_visit_date_can_still_be_back_dated(): void
    {
        $c = $this->makeClient(['name' => 'Backdated Guest']);

        $this->actingAs($this->user)->post("/clients/{$c->id}/visits", [
            'visit_date'      => '2026-07-20',
            'meeting_purpose' => 'Logged late',
        ])->assertRedirect();

        // Target the logged visit specifically — visits() is ordered newest
        // first, so the intake visit would otherwise come back.
        $logged = $c->visits()->where('purpose', 'Logged late')->firstOrFail();
        $this->assertSame('2026-07-20', $logged->visit_date->toDateString());
    }

    // ── Edit form ───────────────────────────────────────────────────────

    public function test_edit_form_prefills_its_fields(): void
    {
        $c = $this->makeClient([
            'name'        => 'Prefill Guest',
            'phone'       => '01712345678',
            'designation' => 'Managing Director',
        ]);

        // These rendered blank once, so saving the form wiped them.
        $this->actingAs($this->user)->get("/clients/{$c->id}/edit")
            ->assertOk()
            ->assertSee('value="01712345678"', false)
            ->assertSee('value="Managing Director"', false);
    }

    public function test_retired_fields_keep_their_stored_values(): void
    {
        // client_mobile was dropped from the forms — it duplicated phone on
        // every record. The column stays, and editing a guest must not wipe
        // what is already there just because the input is gone.
        $c = $this->makeClient([
            'name'          => 'Legacy Values Guest',
            'phone'         => '01712345678',
            'client_mobile' => '01999888777',
            'org_phone'     => '029887766',
            'goal'          => 'Original stated goal',
        ]);

        $this->actingAs($this->user)->put("/clients/{$c->id}", [
            'name'  => 'Legacy Values Guest',
            'phone' => '01712345678',
        ])->assertRedirect();

        $c->refresh();
        $this->assertSame('01999888777', $c->client_mobile);
        $this->assertSame('029887766', $c->org_phone);
        $this->assertSame('Original stated goal', $c->goal);
    }
}
