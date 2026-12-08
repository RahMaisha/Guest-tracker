<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientVisit;
use App\Models\Employee;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `visits` is now the single source of truth for arrivals.
 *
 * The old `client_visits` table is deliberately kept — its rows were copied
 * into `visits`, never moved — so these tests also guard that the archive
 * stays intact and reachable.
 */
class VisitCutoverTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    // ── The split-brain this fixes ──────────────────────────────────────

    public function test_a_visit_logged_from_the_guest_record_appears_on_attendance(): void
    {
        $client = Client::create([
            'name' => 'Returning Guest', 'user_id' => $this->user->id, 'intake_at' => now(),
        ]);

        $this->actingAs($this->user)
            ->post("/clients/{$client->id}/visits", ['meeting_purpose' => 'Second meeting'])
            ->assertRedirect();

        // Before the cutover this wrote to client_visits and never showed here.
        $this->actingAs($this->user)->get(route('visits.index'))
            ->assertOk()
            ->assertSee('Returning Guest');

        $this->assertSame(1, Visit::inBuilding()->count());
    }

    public function test_a_backdated_visit_is_not_put_in_the_building(): void
    {
        $client = Client::create([
            'name' => 'Late Logged', 'user_id' => $this->user->id, 'intake_at' => now(),
        ]);

        $this->actingAs($this->user)->post("/clients/{$client->id}/visits", [
            'visit_date'      => today()->subDays(10)->toDateString(),
            'meeting_purpose' => 'Historic note',
        ])->assertRedirect();

        $visit = $client->visits()->first();
        $this->assertSame(Visit::COMPLETED, $visit->status);
        $this->assertNull($visit->check_in_at);
        $this->assertSame(0, Visit::inBuilding()->count());
    }

    // ── Intake is itself a visit ────────────────────────────────────────

    public function test_creating_a_guest_records_their_first_arrival(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-08-04 11:15:00'));

        $this->actingAs($this->user)->post('/clients', [
            'name'            => 'Brand New Guest',
            'meeting_purpose' => 'First enquiry',
        ])->assertRedirect();

        $client = Client::where('name', 'Brand New Guest')->firstOrFail();
        $visit  = $client->visits()->firstOrFail();

        $this->assertSame(1, $client->visits()->count());
        $this->assertSame('First enquiry', $visit->purpose);
        $this->assertSame('2026-08-04 11:15:00', $visit->check_in_at->format('Y-m-d H:i:s'));
        $this->assertSame(Visit::CHECKED_IN, $visit->status);
    }

    public function test_intake_visit_links_to_the_chosen_host(): void
    {
        $host = Employee::create(['name' => 'Cameron Wells', 'designation' => 'Manager Admin']);

        $this->actingAs($this->user)->post('/clients', [
            'name'            => 'Hosted Arrival',
            'visiting_person' => $host->full_label,
            'host_id'         => $host->id,
        ])->assertRedirect();

        $visit = Client::where('name', 'Hosted Arrival')->firstOrFail()->visits()->firstOrFail();

        $this->assertSame($host->id, $visit->host_id);
        $this->assertFalse($visit->is_walk_in);
    }

    // ── The archive is preserved ────────────────────────────────────────

    public function test_the_old_client_visits_table_still_exists(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasTable('client_visits'),
            'client_visits must be retained — it is the source data behind the migration.'
        );
    }

    public function test_archived_rows_are_still_readable(): void
    {
        $client = Client::create([
            'name' => 'Old Guest', 'user_id' => $this->user->id, 'intake_at' => now()->subYear(),
        ]);

        DB::table('client_visits')->insert([
            'client_id'       => $client->id,
            'visit_date'      => '2025-09-01',
            'meeting_purpose' => 'Archived meeting',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        // Reachable through the explicit legacy relation...
        $legacy = $client->legacyVisits()->first();
        $this->assertInstanceOf(ClientVisit::class, $legacy);
        $this->assertSame('Archived meeting', $legacy->meeting_purpose);

        // ...while visits() reads the new table.
        $this->assertSame(0, $client->visits()->count());
    }

    public function test_logging_a_visit_does_not_write_to_the_archive(): void
    {
        $client = Client::create([
            'name' => 'Current Guest', 'user_id' => $this->user->id, 'intake_at' => now(),
        ]);

        $before = DB::table('client_visits')->count();

        $this->actingAs($this->user)->post("/clients/{$client->id}/visits", ['meeting_purpose' => 'New meeting']);

        $this->assertSame($before, DB::table('client_visits')->count(), 'The archive must stay frozen.');
        $this->assertSame(1, $client->visits()->count());
    }

    public function test_logging_a_visit_does_not_overwrite_the_original_intake_detail(): void
    {
        $this->actingAs($this->user)->post('/clients', [
            'name'            => 'Detail Guest',
            'meeting_purpose' => 'Original enquiry',
            'meeting_notes'   => 'First conversation notes',
        ])->assertRedirect();

        $client = Client::where('name', 'Detail Guest')->firstOrFail();

        $this->actingAs($this->user)->post("/clients/{$client->id}/visits", [
            'meeting_purpose' => 'Completely different topic',
            'meeting_notes'   => 'Second conversation notes',
        ])->assertRedirect();

        $client->refresh();

        // The intake record keeps its own detail...
        $this->assertSame('Original enquiry', $client->meeting_purpose);
        $this->assertSame('First conversation notes', $client->meeting_notes);

        // ...and both visits keep theirs.
        $purposes = $client->visits()->pluck('purpose')->all();
        $this->assertContains('Original enquiry', $purposes);
        $this->assertContains('Completely different topic', $purposes);
    }

    // ── Guest record rendering ──────────────────────────────────────────

    public function test_guest_record_shows_visits_from_the_new_table(): void
    {
        $client = Client::create([
            'name' => 'Shown Guest', 'user_id' => $this->user->id, 'intake_at' => now(),
        ]);
        $client->visits()->create([
            'visit_date'  => today(),
            'purpose'     => 'Contract signing',
            'status'      => Visit::CHECKED_IN,
            'check_in_at' => now(),
        ]);

        $this->actingAs($this->user)->get("/clients/{$client->id}")
            ->assertOk()
            ->assertSee('Contract signing')
            ->assertSee('In building');
    }

    public function test_search_reaches_into_the_new_visits_table(): void
    {
        $client = Client::create([
            'name' => 'Searchable By Visit', 'user_id' => $this->user->id, 'intake_at' => now(),
        ]);
        $client->visits()->create(['visit_date' => today(), 'purpose' => 'Plot handover']);

        $this->actingAs($this->user)->get('/clients?search=handover')
            ->assertOk()
            ->assertSee('Searchable By Visit');
    }
}
