<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regulars: people who come in constantly.
 *
 * Two independent reasons to be one — staff tagged them, or they keep turning
 * up. The frequency rule is configurable and computed live, never stored, so
 * changing the threshold re-evaluates everyone immediately.
 */
class RegularsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        config(['guestcrm.regular.visits' => 5, 'guestcrm.regular.within_days' => 30]);
    }

    /**
     * @param int $startDaysAgo How far back the most recent visit sits. Pass 1
     *                          when the guest must not already have an open
     *                          visit today — logging a second arrival while one
     *                          is still open is refused.
     */
    private function guest(string $name, int $recentVisits = 0, int $oldVisits = 0, int $startDaysAgo = 0): Client
    {
        $client = Client::create([
            'name' => $name, 'user_id' => $this->user->id, 'intake_at' => now()->subMonths(6),
        ]);

        for ($i = 0; $i < $recentVisits; $i++) {
            $client->visits()->create(['visit_date' => today()->subDays($i + $startDaysAgo)]);
        }
        for ($i = 0; $i < $oldVisits; $i++) {
            $client->visits()->create(['visit_date' => today()->subDays(60 + $i)]);
        }

        return $client;
    }

    // ── The automatic rule ──────────────────────────────────────────────

    public function test_someone_who_keeps_coming_becomes_a_regular(): void
    {
        $regular = $this->guest('Daily Visitor', 5);
        $this->assertTrue($regular->isRegular());
        $this->assertTrue($regular->isAutoRegular());
    }

    public function test_just_below_the_threshold_is_not_a_regular(): void
    {
        $occasional = $this->guest('Occasional Visitor', 4);
        $this->assertFalse($occasional->isRegular());
    }

    public function test_old_visits_do_not_count_towards_the_recent_window(): void
    {
        // Ten visits, but all more than 30 days ago.
        $lapsed = $this->guest('Used To Come', 0, 10);

        $this->assertFalse($lapsed->isAutoRegular(), 'The window is about recency, not lifetime total.');
    }

    public function test_the_threshold_is_configurable(): void
    {
        $guest = $this->guest('Three Timer', 3);
        $this->assertFalse($guest->isRegular());

        // Nothing is stored, so lowering the bar re-evaluates immediately.
        config(['guestcrm.regular.visits' => 3]);
        $this->assertTrue($guest->fresh()->isRegular());
    }

    // ── The manual tag ──────────────────────────────────────────────────

    public function test_staff_can_tag_someone_by_hand(): void
    {
        $guest = $this->guest('Important Contact', 1);

        $this->actingAs($this->user)->patch(route('regulars.tag', $guest))->assertRedirect();

        $guest->refresh();
        $this->assertTrue($guest->is_regular);
        $this->assertTrue($guest->isRegular());
        $this->assertSame($this->user->id, $guest->regular_tagged_by);
        $this->assertNotNull($guest->regular_tagged_at);
    }

    public function test_untagging_removes_someone_who_only_had_the_tag(): void
    {
        $guest = $this->guest('Tagged Only', 1);
        $this->actingAs($this->user)->patch(route('regulars.tag', $guest));

        $this->actingAs($this->user)->delete(route('regulars.untag', $guest))->assertRedirect();

        $this->assertFalse($guest->fresh()->isRegular());
    }

    public function test_untagging_leaves_a_frequent_visitor_on_the_list(): void
    {
        // Tagged *and* frequent — the two reasons are independent.
        $guest = $this->guest('Tagged And Frequent', 6);
        $this->actingAs($this->user)->patch(route('regulars.tag', $guest));

        $this->actingAs($this->user)->delete(route('regulars.untag', $guest));

        $guest->refresh();
        $this->assertFalse($guest->is_regular, 'The manual tag is gone...');
        $this->assertTrue($guest->isRegular(), '...but they still qualify on frequency.');
    }

    // ── The channel ─────────────────────────────────────────────────────

    public function test_the_channel_lists_both_kinds(): void
    {
        $frequent = $this->guest('Frequent Person', 6);
        $tagged   = $this->guest('Tagged Person', 1);
        $this->actingAs($this->user)->patch(route('regulars.tag', $tagged));
        $this->guest('Rare Person', 1);

        $this->actingAs($this->user)->get(route('regulars.index'))
            ->assertOk()
            ->assertSee('Frequent Person')
            ->assertSee('Tagged Person')
            ->assertDontSee('Rare Person');
    }

    public function test_the_channel_can_filter_to_each_kind(): void
    {
        $this->guest('Frequent Person', 6);
        $tagged = $this->guest('Tagged Person', 1);
        $this->actingAs($this->user)->patch(route('regulars.tag', $tagged));
        $this->flushSession();

        $this->actingAs($this->user)->get(route('regulars.index', ['type' => 'tagged']))
            ->assertOk()->assertSee('Tagged Person')->assertDontSee('Frequent Person');

        $this->actingAs($this->user)->get(route('regulars.index', ['type' => 'frequent']))
            ->assertOk()->assertSee('Frequent Person')->assertDontSee('Tagged Person');
    }

    public function test_one_tap_logs_an_arrival_without_retyping(): void
    {
        // Not already here today — that is when the button is offered.
        $regular = $this->guest('One Tap Guest', 5, 0, 1);
        $before  = $regular->visits()->count();

        $this->actingAs($this->user)->post(route('visits.store', $regular))->assertRedirect();

        $this->assertSame($before + 1, $regular->visits()->count());
        $this->assertSame(1, Client::visitedOn(today())->where('id', $regular->id)->count());
        $this->assertSame(1, Client::count(), 'No new record should be created for a returning regular.');
    }

    public function test_someone_already_here_is_not_offered_another_arrival(): void
    {
        $regular = $this->guest('Already Here', 5); // most recent visit is today

        $this->actingAs($this->user)->get(route('regulars.index'))
            ->assertOk()
            ->assertSee('Here today');
    }

    public function test_the_guest_record_shows_the_regular_badge(): void
    {
        $regular = $this->guest('Badge Guest', 5);

        $this->actingAs($this->user)->get(route('clients.show', $regular))
            ->assertOk()
            ->assertSee('Regular');
    }

    public function test_recent_count_is_not_queried_per_row(): void
    {
        foreach (range(1, 5) as $n) {
            $this->guest("Regular $n", 6);
        }

        $queries = 0;
        \Illuminate\Support\Facades\DB::listen(function () use (&$queries) { $queries++; });

        $this->actingAs($this->user)->get(route('regulars.index'))->assertOk();

        // Five regulars must not mean five extra count queries.
        $this->assertLessThan(20, $queries, "Too many queries for the regulars list ($queries).");
    }
}
