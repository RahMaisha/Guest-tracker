<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Employee;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The front-desk arrival flow: request → host decision → check in → check out.
 */
class VisitFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $frontDesk;
    private User $ceoUser;
    private Employee $ceo;
    private Employee $designer;
    private Client $guest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin     = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->frontDesk = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $this->ceoUser   = User::factory()->create(['role' => 'staff', 'is_active' => true]);

        $this->ceo = Employee::create([
            'name' => 'Alex Carter', 'designation' => 'CEO',
            'is_stakeholder' => true, 'user_id' => $this->ceoUser->id,
        ]);

        $this->designer = Employee::create([
            'name' => 'Robin Hayes', 'designation' => 'Graphic Designer',
            'is_stakeholder' => false,
        ]);

        $this->guest = Client::create([
            'name' => 'Visiting Guest', 'user_id' => $this->frontDesk->id, 'intake_at' => now(),
        ]);
    }

    private function logArrival(array $extra = [])
    {
        return $this->actingAs($this->frontDesk)
            ->post(route('visits.store', $this->guest), $extra);
    }

    // ── Request routing ─────────────────────────────────────────────────

    public function test_guest_for_a_stakeholder_starts_pending(): void
    {
        $this->logArrival(['host_id' => $this->ceo->id])->assertRedirect();

        $visit = Visit::firstOrFail();
        $this->assertSame(Visit::PENDING, $visit->status);
        $this->assertSame($this->ceo->id, $visit->host_id);
        $this->assertSame($this->frontDesk->id, $visit->requested_by);
    }

    public function test_guest_for_a_non_stakeholder_is_approved_immediately(): void
    {
        // No point queueing a decision for someone who has no request screen.
        $this->logArrival(['host_id' => $this->designer->id])->assertRedirect();

        $this->assertSame(Visit::APPROVED, Visit::firstOrFail()->status);
    }

    public function test_guest_with_nobody_to_meet_is_a_walk_in(): void
    {
        $this->logArrival()->assertRedirect();

        $visit = Visit::firstOrFail();
        $this->assertTrue($visit->is_walk_in);
        $this->assertSame(Visit::APPROVED, $visit->status);
        $this->assertSame('Visitor', $visit->purpose);
        $this->assertFalse($visit->needsApproval());
    }

    // ── Host decisions ──────────────────────────────────────────────────

    public function test_host_can_approve_their_own_request(): void
    {
        $this->logArrival(['host_id' => $this->ceo->id]);
        $visit = Visit::firstOrFail();

        $this->actingAs($this->ceoUser)->patch(route('visits.approve', $visit))->assertRedirect();

        $visit->refresh();
        $this->assertSame(Visit::APPROVED, $visit->status);
        $this->assertSame($this->ceoUser->id, $visit->decided_by);
        $this->assertNotNull($visit->decided_at);
    }

    public function test_rejection_is_kept_with_its_reason(): void
    {
        $this->logArrival(['host_id' => $this->ceo->id]);
        $visit = Visit::firstOrFail();

        $this->actingAs($this->ceoUser)
            ->patch(route('visits.reject', $visit), ['reason' => 'Not available today'])
            ->assertRedirect();

        $visit->refresh();
        $this->assertSame(Visit::REJECTED, $visit->status);
        $this->assertSame('Not available today', $visit->decision_reason);
        // The record survives — it is the evidence the person came.
        $this->assertDatabaseHas('visits', ['id' => $visit->id]);
    }

    public function test_another_staff_member_cannot_decide_someone_elses_request(): void
    {
        $this->logArrival(['host_id' => $this->ceo->id]);
        $visit = Visit::firstOrFail();

        $this->actingAs($this->frontDesk)->patch(route('visits.approve', $visit))->assertForbidden();
        $this->assertSame(Visit::PENDING, $visit->fresh()->status);
    }

    public function test_admin_can_decide_on_behalf_of_a_host(): void
    {
        $this->logArrival(['host_id' => $this->ceo->id]);
        $visit = Visit::firstOrFail();

        $this->actingAs($this->admin)->patch(route('visits.approve', $visit))->assertRedirect();
        $this->assertSame(Visit::APPROVED, $visit->fresh()->status);
    }

    // ── Check in / out ──────────────────────────────────────────────────

    public function test_check_in_is_stamped_at_the_moment_of_the_click(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-08-04 10:00:00'));
        $this->logArrival(['host_id' => $this->designer->id]);
        $visit = Visit::firstOrFail();

        $this->travelTo(\Carbon\Carbon::parse('2026-08-04 10:23:00'));
        $this->actingAs($this->frontDesk)->patch(route('visits.checkIn', $visit))->assertRedirect();

        $visit->refresh();
        $this->assertSame(Visit::CHECKED_IN, $visit->status);
        $this->assertSame('2026-08-04 10:23:00', $visit->check_in_at->format('Y-m-d H:i:s'));
        $this->assertSame($this->frontDesk->id, $visit->checked_in_by);
    }

    public function test_front_desk_can_admit_a_guest_before_the_host_responds(): void
    {
        $this->logArrival(['host_id' => $this->ceo->id]);
        $visit = Visit::firstOrFail();
        $this->assertTrue($visit->isPending());

        $this->actingAs($this->frontDesk)
            ->patch(route('visits.checkIn', $visit), ['override_reason' => 'Guest waiting at reception'])
            ->assertRedirect();

        $visit->refresh();
        $this->assertSame(Visit::CHECKED_IN, $visit->status);
        $this->assertTrue($visit->wasOverridden(), 'The override must be recorded, not hidden.');
        $this->assertSame('Guest waiting at reception', $visit->override_reason);
        $this->assertSame($this->frontDesk->id, $visit->overridden_by);
    }

    public function test_override_still_records_a_reason_when_none_is_given(): void
    {
        $this->logArrival(['host_id' => $this->ceo->id]);
        $visit = Visit::firstOrFail();

        $this->actingAs($this->frontDesk)->patch(route('visits.checkIn', $visit));

        $this->assertNotNull($visit->fresh()->override_reason);
    }

    public function test_a_rejected_guest_cannot_be_checked_in(): void
    {
        $this->logArrival(['host_id' => $this->ceo->id]);
        $visit = Visit::firstOrFail();
        $this->actingAs($this->ceoUser)->patch(route('visits.reject', $visit));

        $this->actingAs($this->frontDesk)->patch(route('visits.checkIn', $visit));

        $visit->refresh();
        $this->assertNull($visit->check_in_at);
        $this->assertSame(Visit::REJECTED, $visit->status);
    }

    public function test_anyone_signed_in_can_check_a_guest_out(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-08-04 10:00:00'));
        $this->logArrival(['host_id' => $this->designer->id]);
        $visit = Visit::firstOrFail();
        $this->actingAs($this->frontDesk)->patch(route('visits.checkIn', $visit));

        $this->travelTo(\Carbon\Carbon::parse('2026-08-04 11:30:00'));
        $this->actingAs($this->ceoUser)->patch(route('visits.checkOut', $visit))->assertRedirect();

        $visit->refresh();
        $this->assertSame(Visit::CHECKED_OUT, $visit->status);
        $this->assertSame(90, $visit->dwellMinutes());
        $this->assertSame('1h 30m', $visit->dwellForHumans());
    }

    public function test_check_out_before_check_in_is_refused(): void
    {
        $this->logArrival(['host_id' => $this->designer->id]);
        $visit = Visit::firstOrFail();

        $this->actingAs($this->frontDesk)->patch(route('visits.checkOut', $visit));

        $this->assertNull($visit->fresh()->check_out_at);
    }

    public function test_double_check_in_does_not_move_the_timestamp(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-08-04 10:00:00'));
        $this->logArrival(['host_id' => $this->designer->id]);
        $visit = Visit::firstOrFail();
        $this->actingAs($this->frontDesk)->patch(route('visits.checkIn', $visit));
        $first = $visit->fresh()->check_in_at;

        $this->travelTo(\Carbon\Carbon::parse('2026-08-04 12:00:00'));
        $this->actingAs($this->frontDesk)->patch(route('visits.checkIn', $visit));

        $this->assertEquals($first, $visit->fresh()->check_in_at);
    }

    // ── Dashboards ──────────────────────────────────────────────────────

    public function test_stakeholder_sees_only_their_own_queue(): void
    {
        $otherStakeholder = Employee::create([
            'name' => 'Priya Nair', 'designation' => 'Managing Director', 'is_stakeholder' => true,
        ]);
        $otherGuest = Client::create([
            'name' => 'Someone Elses Guest', 'user_id' => $this->frontDesk->id, 'intake_at' => now(),
        ]);

        $this->logArrival(['host_id' => $this->ceo->id]);
        $this->actingAs($this->frontDesk)->post(route('visits.store', $otherGuest), ['host_id' => $otherStakeholder->id]);

        $this->actingAs($this->ceoUser)->get(route('stakeholder.index'))
            ->assertOk()
            ->assertSee('Visiting Guest')
            ->assertDontSee('Someone Elses Guest');
    }

    public function test_non_stakeholder_cannot_open_the_dashboard(): void
    {
        $this->actingAs($this->frontDesk)->get(route('stakeholder.index'))->assertForbidden();
    }

    public function test_admin_sees_every_queue(): void
    {
        $this->logArrival(['host_id' => $this->ceo->id]);

        $this->actingAs($this->admin)->get(route('stakeholder.index'))
            ->assertOk()
            ->assertSee('Visiting Guest');
    }

    public function test_attendance_page_counts_who_is_in_the_building(): void
    {
        $this->logArrival(['host_id' => $this->designer->id]);
        $visit = Visit::firstOrFail();
        $this->actingAs($this->frontDesk)->patch(route('visits.checkIn', $visit));

        $this->actingAs($this->frontDesk)->get(route('visits.index'))
            ->assertOk()
            ->assertSee('In the building')
            ->assertSee('Visiting Guest');

        $this->assertSame(1, Visit::inBuilding()->count());

        $this->actingAs($this->frontDesk)->patch(route('visits.checkOut', $visit));
        $this->assertSame(0, Visit::inBuilding()->count());
    }
}
