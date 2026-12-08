<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Employee;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The one-off migration that lifts existing history into `visits`.
 *
 * It runs against an empty database during the test bootstrap, which proves
 * nothing — so these tests build realistic legacy data and re-run the
 * migration's logic against it.
 */
class VisitHistoryMigrationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        // Clear whatever the bootstrap migration produced so each test starts clean.
        DB::table('visits')->delete();
        DB::table('client_visits')->delete();
    }

    /** Re-run the data migration over the current tables. */
    private function runMigration(): void
    {
        $migration = require database_path('migrations/2026_08_04_160000_migrate_history_into_visits_table.php');
        $migration->up();
    }

    private function legacyClient(array $attrs = []): Client
    {
        return Client::create(array_merge([
            'name'      => 'Legacy Guest',
            'user_id'   => $this->user->id,
            'intake_at' => now()->subMonths(2),
        ], $attrs));
    }

    public function test_intake_becomes_the_first_visit(): void
    {
        $client = $this->legacyClient([
            'intake_at'       => '2026-06-01 11:30:00',
            'meeting_purpose' => 'Initial enquiry',
            'organization'    => 'Beta Corp',
        ]);

        $this->runMigration();

        $visit = Visit::where('client_id', $client->id)->firstOrFail();

        $this->assertSame(Visit::COMPLETED, $visit->status);
        $this->assertSame('2026-06-01', $visit->visit_date->toDateString());
        $this->assertSame('Initial enquiry', $visit->purpose);
        $this->assertSame('Beta Corp', $visit->organization);
        // intake_at genuinely records arrival, so it carries across.
        $this->assertSame('2026-06-01 11:30:00', $visit->check_in_at->format('Y-m-d H:i:s'));
    }

    public function test_each_logged_visit_becomes_its_own_row(): void
    {
        $client = $this->legacyClient();

        DB::table('client_visits')->insert([
            ['client_id' => $client->id, 'visit_date' => '2026-07-01', 'meeting_purpose' => 'Second meeting', 'created_at' => now(), 'updated_at' => now()],
            ['client_id' => $client->id, 'visit_date' => '2026-07-15', 'meeting_purpose' => 'Third meeting',  'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->runMigration();

        // Intake + two logged visits.
        $this->assertSame(3, Visit::where('client_id', $client->id)->count());

        $purposes = Visit::where('client_id', $client->id)->pluck('purpose')->all();
        $this->assertContains('Second meeting', $purposes);
        $this->assertContains('Third meeting', $purposes);
    }

    public function test_typed_host_names_are_matched_to_staff(): void
    {
        // Seeded by the create_employees migration.
        $ceo = Employee::where('name', 'Alex Carter')->firstOrFail();

        $client = $this->legacyClient(['visiting_person' => 'Alex Carter — CEO']);

        $this->runMigration();

        $visit = Visit::where('client_id', $client->id)->firstOrFail();
        $this->assertSame($ceo->id, $visit->host_id);
        // The typed text is preserved regardless.
        $this->assertSame('Alex Carter — CEO', $visit->host_name_raw);
    }

    public function test_matching_survives_dash_and_spacing_differences(): void
    {
        $e = Employee::create(['name' => 'Sam Rivera', 'designation' => 'Events & PR Manager']);

        $client = $this->legacyClient(['visiting_person' => 'Sam  Rivera - Events & PR Manager']);

        $this->runMigration();

        $this->assertSame($e->id, Visit::where('client_id', $client->id)->first()->host_id);
    }

    public function test_ambiguous_names_are_left_unlinked_rather_than_guessed(): void
    {
        // Two different people with the same name — which one a bare "Kamal
        // Hossain" means is a coin flip, so it must not be linked at all.
        Employee::create(['name' => 'Kamal Hossain', 'designation' => 'Sales Manager']);
        Employee::create(['name' => 'Kamal Hossain', 'designation' => 'Site Engineer']);

        $client = $this->legacyClient(['visiting_person' => 'Kamal Hossain']);

        $this->runMigration();

        $visit = Visit::where('client_id', $client->id)->firstOrFail();
        $this->assertNull($visit->host_id, 'An ambiguous name must not be linked to a guess.');
        $this->assertSame('Kamal Hossain', $visit->host_name_raw);
    }

    public function test_a_unique_name_still_links_even_with_a_duplicate_elsewhere(): void
    {
        // The ambiguity guard must not become a blanket refusal to match.
        Employee::create(['name' => 'Kamal Hossain', 'designation' => 'Sales Manager']);
        Employee::create(['name' => 'Kamal Hossain', 'designation' => 'Site Engineer']);

        $unique = Employee::where('name', 'Robin Hayes')->firstOrFail();
        $client = $this->legacyClient(['visiting_person' => 'Robin Hayes']);

        $this->runMigration();

        $this->assertSame($unique->id, Visit::where('client_id', $client->id)->first()->host_id);
    }

    public function test_unknown_host_keeps_the_typed_name(): void
    {
        $client = $this->legacyClient(['visiting_person' => 'Someone Who Left Years Ago']);

        $this->runMigration();

        $visit = Visit::where('client_id', $client->id)->firstOrFail();
        $this->assertNull($visit->host_id);
        $this->assertSame('Someone Who Left Years Ago', $visit->host_name_raw);
        $this->assertFalse($visit->is_walk_in);
    }

    public function test_historic_blank_host_is_not_assumed_to_be_a_walk_in(): void
    {
        // In the real data 113 of 135 arrivals have a blank visiting_person —
        // the field simply wasn't filled in. Marking all of those as "nobody to
        // visit" would be inventing facts, so they migrate as host-not-recorded.
        $client = $this->legacyClient(['visiting_person' => null]);

        $this->runMigration();

        $visit = Visit::where('client_id', $client->id)->firstOrFail();
        $this->assertFalse($visit->is_walk_in);
        $this->assertNull($visit->host_id);
        $this->assertNull($visit->host_name_raw);
    }

    public function test_honorifics_are_stripped_when_matching(): void
    {
        // Seeded by the create_employees migration — don't create a duplicate.
        $e = Employee::where('name', 'Sam Rivera')->firstOrFail();

        // The front desk types "Sam Rivera sir" — same person.
        $client = $this->legacyClient(['visiting_person' => 'Sam Rivera sir']);

        $this->runMigration();

        $visit = Visit::where('client_id', $client->id)->firstOrFail();
        $this->assertSame($e->id, $visit->host_id);
        $this->assertSame('Sam Rivera sir', $visit->host_name_raw, 'The typed text is preserved.');
    }

    public function test_confirmed_shorthand_resolves_via_the_alias_map(): void
    {
        $e = Employee::where('name', 'Morgan Lee')->firstOrFail();

        // "Morgan sir" is not a deterministic match, but the client confirmed
        // who it means, so it lives in Employee::NAME_ALIASES.
        $client = $this->legacyClient(['visiting_person' => 'Morgan sir']);

        $this->runMigration();

        $this->assertSame($e->id, Visit::where('client_id', $client->id)->first()->host_id);
    }

    public function test_unconfirmed_partial_names_are_not_fuzzy_matched(): void
    {
        // "Jordan" alone is not in the alias map. Guessing would risk
        // attributing a guest to the wrong host, so it stays unlinked.
        $client = $this->legacyClient(['visiting_person' => 'Jordan']);

        $this->runMigration();

        $this->assertNull(Visit::where('client_id', $client->id)->first()->host_id);
    }

    public function test_client_visits_table_is_left_untouched(): void
    {
        $client = $this->legacyClient();
        DB::table('client_visits')->insert([
            'client_id' => $client->id, 'visit_date' => '2026-07-01',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->runMigration();

        // The source data survives, so the mapping can be re-derived.
        $this->assertSame(1, DB::table('client_visits')->count());
    }

    public function test_soft_deleted_clients_still_migrate(): void
    {
        $client = $this->legacyClient(['name' => 'Deleted Guest']);
        $client->delete();

        $this->runMigration();

        $this->assertSame(1, Visit::where('client_id', $client->id)->count());
    }
}
