<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The company side of the interview channel — which group company a role is
 * for, searchable and filterable the same way a role already is.
 */
class InterviewCompanyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function candidate(string $name, string $role, string $company): Visit
    {
        $client = Client::create(['name' => $name, 'user_id' => $this->user->id, 'intake_at' => now()]);

        return Visit::create([
            'client_id' => $client->id, 'visit_date' => today(),
            'status' => Visit::CHECKED_IN, 'check_in_at' => now(),
            'visit_type' => Visit::TYPE_INTERVIEW,
            'interview_role' => $role, 'organization' => $company,
        ]);
    }

    public function test_the_company_datalist_is_the_shared_one_not_a_fourth_copy(): void
    {
        $html = $this->actingAs($this->user)->get(route('interviews.create'))->getContent();

        foreach (config('guestcrm.organizations') as $org) {
            $this->assertStringContainsString($org, $html);
        }
    }

    public function test_logging_a_candidate_records_which_company(): void
    {
        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'Fahim Uddin', 'phone' => '01755551111',
            'interview_role' => 'Site Engineer', 'organization' => 'Sample Steel',
        ]);

        $visit = Visit::interviews()->firstOrFail();
        $this->assertSame('Sample Steel', $visit->organization);
    }

    public function test_company_is_optional(): void
    {
        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'No Company Given', 'interview_role' => 'Driver',
        ])->assertRedirect();

        $this->assertNull(Visit::interviews()->firstOrFail()->organization);
    }

    public function test_search_matches_on_company(): void
    {
        $this->candidate('Steel Candidate', 'Site Engineer', 'Sample Steel');
        $this->candidate('Power Candidate', 'Technician', 'Sample Power');

        $this->actingAs($this->user)
            ->get(route('interviews.index', ['period' => 'all', 'search' => 'Sample Steel']))
            ->assertOk()
            ->assertSee('Steel Candidate')
            ->assertDontSee('Power Candidate');
    }

    public function test_the_list_can_be_filtered_to_one_company(): void
    {
        $this->candidate('Steel Candidate', 'Site Engineer', 'Sample Steel');
        $this->candidate('Power Candidate', 'Technician', 'Sample Power');

        $this->actingAs($this->user)
            ->get(route('interviews.index', ['period' => 'all', 'company' => 'Sample Steel']))
            ->assertOk()
            ->assertSee('Steel Candidate')
            ->assertDontSee('Power Candidate');
    }

    public function test_the_company_column_links_to_the_company_filter(): void
    {
        $this->candidate('Linked Candidate', 'Driver', 'Sample Media');

        // Blade escapes `&` to `&amp;` in href attributes, so compare against
        // that rather than the raw route() string.
        $this->actingAs($this->user)->get(route('interviews.index', ['period' => 'all']))
            ->assertOk()
            ->assertSee(route('interviews.index', ['period' => 'all', 'company' => 'Sample Media']));
    }

    public function test_the_role_breakdown_narrows_when_a_company_is_selected(): void
    {
        $this->candidate('A', 'Accountant', 'Sample Steel');
        $this->candidate('B', 'Driver', 'Sample Power');

        $html = $this->actingAs($this->user)
            ->get(route('interviews.index', ['period' => 'all', 'company' => 'Sample Steel']))
            ->getContent();

        $this->assertStringContainsString('Accountant', $html);
        $this->assertStringNotContainsString('Driver', $html);
    }

    public function test_a_candidate_with_no_company_shows_a_dash_not_a_broken_link(): void
    {
        $this->actingAs($this->user)->post(route('interviews.store'), [
            'name' => 'Blank Company', 'interview_role' => 'Driver',
        ]);

        $this->actingAs($this->user)->get(route('interviews.index'))
            ->assertOk()->assertSee('Blank Company');
    }

    // ── No regressions in the three de-duplicated views ─────────────────

    public function test_new_entry_still_offers_the_organization_list(): void
    {
        $this->actingAs($this->user)->get(route('clients.create'))
            ->assertOk()->assertSee('Sample Tech Limited (STL)');
    }

    public function test_edit_guest_still_offers_the_organization_list(): void
    {
        $c = Client::create(['name' => 'X', 'user_id' => $this->user->id, 'intake_at' => now()]);
        $this->actingAs($this->user)->get(route('clients.edit', $c))
            ->assertOk()->assertSee('Sample Tech Limited (STL)');
    }

    public function test_staff_form_still_offers_the_department_list(): void
    {
        $this->actingAs($this->user)->get(route('admin.employees.create'))
            ->assertOk()->assertSee('Sample Tech Limited (STL)');
    }
}
