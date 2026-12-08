<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\IdCard;
use App\Models\User;
use App\Models\Visit;
use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Sidebar badge counts. These were inline queries in the layout, so every
 * page paid for four extra round trips.
 */
class NavComposerTest extends TestCase
{
    use RefreshDatabase;

    public function test_nav_counts_are_resolved_once_per_request(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $queries = 0;
        DB::listen(function ($q) use (&$queries) {
            if (str_contains($q->sql, 'count(*)')) {
                $queries++;
            }
        });

        $this->actingAs($admin)->get('/attendance')->assertOk();

        // Sidebar needs clients, trashed and cards-out. Anything much beyond
        // that means the layout has started querying inline again.
        $this->assertLessThanOrEqual(6, $queries, "Too many count queries on a page render ($queries).");
    }

    public function test_non_admin_does_not_pay_for_the_recycle_bin_count(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);

        $trashQueries = 0;
        DB::listen(function ($q) use (&$trashQueries) {
            // onlyTrashed() specifically — a plain Client::count() also
            // mentions deleted_at, because the model is soft-deleting.
            if (str_contains($q->sql, 'deleted_at is not null')) {
                $trashQueries++;
            }
        });

        $this->actingAs($staff)->get('/attendance')->assertOk();

        $this->assertSame(0, $trashQueries, 'Only admins see the recycle bin, so only they should query it.');
    }

    public function test_cards_out_count_reflects_reality(): void
    {
        $user   = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $card   = IdCard::create(['card_number' => 'N-01']);
        $client = Client::create(['name' => 'Badge Holder', 'user_id' => $user->id, 'intake_at' => now()]);
        $visit  = Visit::create([
            'client_id' => $client->id, 'visit_date' => today(),
            'status' => Visit::CHECKED_IN, 'check_in_at' => now(),
        ]);

        $this->actingAs($user);
        $this->assertSame(0, \App\View\Composers\NavComposer::counts()['cardsOut']);

        $card->issueTo($visit, $user->id);

        $this->assertSame(1, \App\View\Composers\NavComposer::counts()['cardsOut']);
    }

    public function test_stakeholder_link_shows_only_for_stakeholders(): void
    {
        $plain = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $this->actingAs($plain)->get('/attendance')->assertOk()->assertDontSee('My Guests');

        $hostUser = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        Employee::create([
            'name' => 'A Stakeholder', 'is_stakeholder' => true, 'user_id' => $hostUser->id,
        ]);
        $this->actingAs($hostUser)->get('/attendance')->assertOk()->assertSee('My Guests');
    }

    public function test_counts_do_not_leak_between_requests(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->get('/attendance')->assertOk();

        Client::create(['name' => 'Added After', 'user_id' => $admin->id, 'intake_at' => now()]);

        // No caching, so a second request must reflect the new figure.
        $this->actingAs($admin)->get('/attendance')->assertOk()->assertSee('nav-badge">1<', false);
    }
}
