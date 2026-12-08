<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Folding guests who were entered more than once into a single record.
 *
 * Merging must never destroy anything: the duplicate is soft-deleted with a
 * pointer to where its history went, and the keeper's own data is never
 * overwritten.
 */
class DuplicateMergeTest extends TestCase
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

    private function guest(array $attrs, int $visits = 0, string $phone = '01712345678'): Client
    {
        $client = Client::create(array_merge([
            'name'      => 'Guest',
            'phone'     => $phone,
            'user_id'   => $this->admin->id,
            'intake_at' => now(),
        ], $attrs));

        for ($i = 0; $i < $visits; $i++) {
            $client->visits()->create(['visit_date' => today()->subDays($i)]);
        }

        return $client;
    }

    // ── Detection ───────────────────────────────────────────────────────

    public function test_records_sharing_a_phone_are_grouped(): void
    {
        $this->guest(['name' => 'Rahim Uddin']);
        $this->guest(['name' => 'Rahim U.']);
        $this->guest(['name' => 'Someone Else'], 0, '01999888777');

        $groups = Client::duplicateGroups();

        $this->assertCount(1, $groups);
        $this->assertCount(2, $groups->first());
    }

    public function test_different_formats_of_the_same_number_group_together(): void
    {
        $this->guest(['name' => 'A'], 0, '01712-345678');
        $this->guest(['name' => 'B'], 0, '+8801712345678');

        $this->assertCount(1, Client::duplicateGroups());
    }

    public function test_a_unique_number_is_not_a_duplicate(): void
    {
        $this->guest(['name' => 'Only One']);

        $this->assertCount(0, Client::duplicateGroups());
    }

    // ── Merging ─────────────────────────────────────────────────────────

    public function test_merging_moves_every_visit_to_the_keeper(): void
    {
        $keeper = $this->guest(['name' => 'Rahim Uddin'], 2);
        $dupe   = $this->guest(['name' => 'Rahim U.'], 3);

        $this->actingAs($this->admin)->post(route('admin.duplicates.merge'), [
            'keep_id'   => $keeper->id,
            'merge_ids' => [$dupe->id],
        ])->assertRedirect();

        $this->assertSame(5, $keeper->fresh()->visits()->count());
        $this->assertSame(0, Visit::where('client_id', $dupe->id)->count());
    }

    public function test_the_duplicate_is_soft_deleted_not_destroyed(): void
    {
        $keeper = $this->guest(['name' => 'Keeper']);
        $dupe   = $this->guest(['name' => 'Duplicate']);

        $this->actingAs($this->admin)->post(route('admin.duplicates.merge'), [
            'keep_id' => $keeper->id, 'merge_ids' => [$dupe->id],
        ]);

        $this->assertSoftDeleted('clients', ['id' => $dupe->id]);
        $this->assertNotNull(Client::withTrashed()->find($dupe->id), 'The row must survive.');
    }

    public function test_the_merge_is_traceable(): void
    {
        $keeper = $this->guest(['name' => 'Keeper']);
        $dupe   = $this->guest(['name' => 'Duplicate']);

        $this->actingAs($this->admin)->post(route('admin.duplicates.merge'), [
            'keep_id' => $keeper->id, 'merge_ids' => [$dupe->id],
        ]);

        $merged = Client::withTrashed()->find($dupe->id);

        $this->assertTrue($merged->wasMerged());
        $this->assertSame($keeper->id, $merged->merged_into_id);
        $this->assertSame($this->admin->id, $merged->merged_by);
        $this->assertNotNull($merged->merged_at);
        $this->assertSame('Keeper', $merged->mergedInto->name);
    }

    public function test_blank_fields_are_filled_in_from_the_duplicate(): void
    {
        $keeper = $this->guest(['name' => 'Rahim Uddin', 'designation' => null, 'client_email' => null]);
        $dupe   = $this->guest([
            'name' => 'Rahim U.', 'designation' => 'Director', 'client_email' => 'rahim@example.com',
        ]);

        $this->actingAs($this->admin)->post(route('admin.duplicates.merge'), [
            'keep_id' => $keeper->id, 'merge_ids' => [$dupe->id],
        ]);

        $keeper->refresh();
        $this->assertSame('Director', $keeper->designation);
        $this->assertSame('rahim@example.com', $keeper->client_email);
    }

    public function test_the_keepers_own_data_is_never_overwritten(): void
    {
        $keeper = $this->guest(['name' => 'Correct Name', 'designation' => 'Managing Director']);
        $dupe   = $this->guest(['name' => 'Typo Nmae',    'designation' => 'Wrong Title']);

        $this->actingAs($this->admin)->post(route('admin.duplicates.merge'), [
            'keep_id' => $keeper->id, 'merge_ids' => [$dupe->id],
        ]);

        $keeper->refresh();
        $this->assertSame('Correct Name', $keeper->name);
        $this->assertSame('Managing Director', $keeper->designation);
    }

    public function test_the_earliest_arrival_becomes_the_intake_date(): void
    {
        $keeper = $this->guest(['name' => 'Keeper', 'intake_at' => now()->subMonth()]);
        $dupe   = $this->guest(['name' => 'Older',  'intake_at' => now()->subYear()]);

        $this->actingAs($this->admin)->post(route('admin.duplicates.merge'), [
            'keep_id' => $keeper->id, 'merge_ids' => [$dupe->id],
        ]);

        $this->assertSame(
            now()->subYear()->toDateString(),
            $keeper->fresh()->intake_at->toDateString(),
            'The guest has been coming since the earlier date.'
        );
    }

    public function test_several_duplicates_merge_at_once(): void
    {
        $keeper = $this->guest(['name' => 'Keeper'], 1);
        $a      = $this->guest(['name' => 'Dupe A'], 2);
        $b      = $this->guest(['name' => 'Dupe B'], 3);

        $this->actingAs($this->admin)->post(route('admin.duplicates.merge'), [
            'keep_id' => $keeper->id, 'merge_ids' => [$a->id, $b->id],
        ])->assertRedirect();

        $this->assertSame(6, $keeper->fresh()->visits()->count());
        $this->assertCount(0, Client::duplicateGroups());
    }

    public function test_a_record_cannot_be_merged_into_itself(): void
    {
        $keeper = $this->guest(['name' => 'Keeper'], 2);

        $this->actingAs($this->admin)->post(route('admin.duplicates.merge'), [
            'keep_id' => $keeper->id, 'merge_ids' => [$keeper->id],
        ])->assertRedirect();

        $this->assertNotNull($keeper->fresh(), 'The keeper must survive.');
        $this->assertSame(2, $keeper->fresh()->visits()->count());
    }

    // ── After merging ───────────────────────────────────────────────────

    public function test_merged_history_shows_under_the_kept_record(): void
    {
        $keeper = $this->guest(['name' => 'Rahim Uddin']);
        $dupe   = $this->guest(['name' => 'Rahim U.']);
        $dupe->visits()->create(['visit_date' => today(), 'purpose' => 'Merged visit']);

        $this->actingAs($this->admin)->post(route('admin.duplicates.merge'), [
            'keep_id' => $keeper->id, 'merge_ids' => [$dupe->id],
        ]);

        $this->actingAs($this->admin)->get(route('clients.show', $keeper))
            ->assertOk()
            ->assertSee('Merged visit');
    }

    public function test_the_duplicate_disappears_from_the_guest_list(): void
    {
        $keeper = $this->guest(['name' => 'Rahim Uddin']);
        $dupe   = $this->guest(['name' => 'Rahim Duplicate']);

        $this->actingAs($this->admin)->post(route('admin.duplicates.merge'), [
            'keep_id' => $keeper->id, 'merge_ids' => [$dupe->id],
        ]);

        $this->actingAs($this->admin)->get('/clients')
            ->assertOk()
            ->assertSee('Rahim Uddin')
            ->assertDontSee('Rahim Duplicate');
    }

    // ── Access ──────────────────────────────────────────────────────────

    public function test_only_admins_can_review_or_merge(): void
    {
        $keeper = $this->guest(['name' => 'Keeper']);
        $dupe   = $this->guest(['name' => 'Dupe']);

        $this->actingAs($this->staff)->get(route('admin.duplicates.index'))->assertForbidden();
        $this->actingAs($this->staff)->post(route('admin.duplicates.merge'), [
            'keep_id' => $keeper->id, 'merge_ids' => [$dupe->id],
        ])->assertForbidden();

        $this->assertNull($dupe->fresh()->deleted_at);
    }

    public function test_the_review_screen_lists_the_candidates(): void
    {
        $this->guest(['name' => 'Rahim Uddin'], 2);
        $this->guest(['name' => 'Rahim U.'], 1);

        $this->actingAs($this->admin)->get(route('admin.duplicates.index'))
            ->assertOk()
            ->assertSee('Rahim Uddin')
            ->assertSee('Rahim U.')
            ->assertSee('Two people can share an office line', false);
    }
}
