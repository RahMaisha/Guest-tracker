<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\EmployeeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The staff list that a guest can be visiting — previously hardcoded in two
 * Blade templates that had drifted apart.
 */
class EmployeeTest extends TestCase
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

    // ── Label parsing ───────────────────────────────────────────────────

    public function test_label_splits_name_from_designation(): void
    {
        $this->assertSame(
            ['name' => 'Jordan Blake', 'designation' => 'Managing Director'],
            Employee::splitLabel('Jordan Blake — Managing Director')
        );

        // Plain hyphen, and a name with no title at all.
        $this->assertSame(
            ['name' => 'Sam Rivera', 'designation' => 'Events & PR Manager'],
            Employee::splitLabel('Sam Rivera - Events & PR Manager')
        );
        $this->assertSame(
            ['name' => 'Someone New', 'designation' => null],
            Employee::splitLabel('Someone New')
        );
    }

    public function test_full_label_round_trips(): void
    {
        $e = Employee::create(['name' => 'Priya Nair', 'designation' => 'Managing Director']);

        $this->assertSame('Priya Nair — Managing Director', $e->full_label);
    }

    // ── Seeding ─────────────────────────────────────────────────────────

    public function test_seeder_imports_the_hardcoded_staff(): void
    {
        $this->seed(EmployeeSeeder::class);

        $this->assertSame(25, Employee::count());

        $ceo = Employee::where('name', 'Alex Carter')->first();
        $this->assertSame('CEO', $ceo->designation);
        $this->assertTrue($ceo->is_stakeholder, 'The CEO should receive visit requests.');

        $designer = Employee::where('name', 'Robin Hayes')->first();
        $this->assertFalse($designer->is_stakeholder);
        $this->assertTrue($designer->is_active);
    }

    public function test_seeder_is_safe_to_rerun(): void
    {
        $this->seed(EmployeeSeeder::class);
        $this->seed(EmployeeSeeder::class);

        $this->assertSame(25, Employee::count());
    }

    public function test_seeder_does_not_overwrite_admin_edits(): void
    {
        $this->seed(EmployeeSeeder::class);

        // Somebody gets promoted.
        Employee::where('name', 'Sidney Park')->update(['designation' => 'Head of Engineering']);

        $this->seed(EmployeeSeeder::class);

        $this->assertSame('Head of Engineering', Employee::where('name', 'Sidney Park')->first()->designation);
    }

    // ── Admin management ────────────────────────────────────────────────

    public function test_admin_can_add_a_staff_member(): void
    {
        $this->actingAs($this->admin)->post(route('admin.employees.store'), [
            'name'           => 'New Joiner',
            'designation'    => 'Sales Executive',
            'department'     => 'Sample Steel',
            'is_active'      => 1,
        ])->assertRedirect(route('admin.employees.index'));

        $this->assertDatabaseHas('employees', ['name' => 'New Joiner', 'designation' => 'Sales Executive']);
    }

    public function test_admin_can_retitle_someone_after_a_promotion(): void
    {
        $e = Employee::create(['name' => 'Rising Star', 'designation' => 'Executive']);

        $this->actingAs($this->admin)->put(route('admin.employees.update', $e), [
            'name'        => 'Rising Star',
            'designation' => 'Senior Manager',
            'is_active'   => 1,
        ])->assertRedirect();

        $this->assertSame('Senior Manager', $e->fresh()->designation);
    }

    public function test_removing_someone_keeps_their_visit_history(): void
    {
        $e = Employee::create(['name' => 'Departing Person']);
        $c = Client::create([
            'name'      => 'Their Guest',
            'user_id'   => $this->admin->id,
            'intake_at' => now(),
            'host_id'   => $e->id,
        ]);

        $this->actingAs($this->admin)->delete(route('admin.employees.destroy', $e))->assertRedirect();

        // Soft deleted, flagged inactive, and the guest record survives.
        $this->assertSoftDeleted('employees', ['id' => $e->id]);
        $this->assertNotNull($c->fresh());
        $this->assertSame($e->id, $c->fresh()->host_id);
    }

    public function test_toggling_active_flips_the_flag(): void
    {
        $e = Employee::create(['name' => 'On Leave', 'is_active' => true]);

        $this->actingAs($this->admin)->patch(route('admin.employees.toggle', $e));
        $this->assertFalse($e->fresh()->is_active);

        $this->actingAs($this->admin)->patch(route('admin.employees.toggle', $e));
        $this->assertTrue($e->fresh()->is_active);
    }

    public function test_non_admin_cannot_manage_staff(): void
    {
        $this->actingAs($this->staff)->get(route('admin.employees.index'))->assertForbidden();
        $this->actingAs($this->staff)->post(route('admin.employees.store'), ['name' => 'Sneaky'])->assertForbidden();
    }

    // ── Front-desk type-ahead ───────────────────────────────────────────

    public function test_typing_a_few_letters_returns_matching_staff(): void
    {
        $this->seed(EmployeeSeeder::class);

        $res = $this->actingAs($this->staff)->getJson(route('employees.search', ['q' => 'jor']));

        $res->assertOk();
        $this->assertSame('Jordan Blake', $res->json('0.name'));
        $this->assertSame('Jordan Blake — Managing Director', $res->json('0.label'));
    }

    public function test_search_matches_on_designation_too(): void
    {
        $this->seed(EmployeeSeeder::class);

        $names = collect($this->actingAs($this->staff)
            ->getJson(route('employees.search', ['q' => 'Housekeeper']))->json())
            ->pluck('name');

        $this->assertContains('Casey Brooks', $names);
        $this->assertContains('Drew Foster', $names);
    }

    public function test_names_starting_with_the_term_rank_first(): void
    {
        Employee::create(['name' => 'Zahir Ahmed']);      // contains "ahmed"
        Employee::create(['name' => 'Ahmed Karim']);      // starts with "ahmed"

        $names = collect($this->actingAs($this->staff)
            ->getJson(route('employees.search', ['q' => 'ahmed']))->json())
            ->pluck('name')->all();

        $this->assertSame(['Ahmed Karim', 'Zahir Ahmed'], $names);
    }

    public function test_inactive_staff_are_not_offered(): void
    {
        Employee::create(['name' => 'Former Employee', 'is_active' => false]);

        $this->actingAs($this->staff)
            ->getJson(route('employees.search', ['q' => 'Former']))
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_search_requires_authentication(): void
    {
        // Web route, so the auth middleware bounces guests to login rather
        // than returning 401. The point is that the staff list is not public.
        Employee::create(['name' => 'Private Person']);

        $this->get(route('employees.search', ['q' => 'Private']))
            ->assertRedirect(route('login'));
    }

    // ── Wiring into the guest forms ─────────────────────────────────────

    public function test_client_forms_use_the_type_ahead_not_a_hardcoded_list(): void
    {
        $c = Client::create(['name' => 'Some Guest', 'user_id' => $this->admin->id, 'intake_at' => now()]);

        foreach ([route('clients.create'), route('clients.edit', $c)] as $url) {
            $html = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('data-host-picker', $html);
            $this->assertStringNotContainsString('visiting-opts', $html, 'The hardcoded datalist should be gone.');
        }
    }

    public function test_picking_a_host_links_the_guest_to_that_staff_record(): void
    {
        $e = Employee::create(['name' => 'Cameron Wells', 'designation' => 'Manager Admin']);

        $this->actingAs($this->admin)->post(route('clients.store'), [
            'name'            => 'Linked Guest',
            'visiting_person' => $e->full_label,
            'host_id'         => $e->id,
        ])->assertRedirect();

        $client = Client::where('name', 'Linked Guest')->firstOrFail();

        $this->assertSame($e->id, $client->host_id);
        $this->assertSame('Cameron Wells', $client->host->name);
    }

    public function test_a_typed_name_not_on_the_list_is_still_accepted(): void
    {
        $this->actingAs($this->admin)->post(route('clients.store'), [
            'name'            => 'Guest For Outsider',
            'visiting_person' => 'Someone Not On The List',
        ])->assertRedirect();

        $client = Client::where('name', 'Guest For Outsider')->firstOrFail();

        $this->assertSame('Someone Not On The List', $client->visiting_person);
        $this->assertNull($client->host_id);
    }
}
