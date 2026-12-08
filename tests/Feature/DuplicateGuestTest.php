<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Catching a returning guest before they become a second record.
 *
 * Duplicates were the biggest data-quality problem: nothing stopped the same
 * person being entered afresh on every visit, which split their history and
 * made the repeat-visit count meaningless.
 */
class DuplicateGuestTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function existingGuest(string $phone = '01712345678'): Client
    {
        $client = Client::create([
            'name'      => 'Rahim Uddin',
            'phone'     => $phone,
            'user_id'   => $this->user->id,
            'intake_at' => now()->subMonths(3),
        ]);

        foreach ([90, 60, 30] as $days) {
            $client->visits()->create(['visit_date' => today()->subDays($days)]);
        }

        return $client;
    }

    private function lookup(string $phone)
    {
        return $this->actingAs($this->user)
            ->getJson(route('clients.lookup', ['phone' => $phone]));
    }

    public function test_a_known_number_returns_the_existing_guest(): void
    {
        $guest = $this->existingGuest();

        $res = $this->lookup('01712345678')->assertOk();

        $this->assertSame($guest->id, $res->json('0.id'));
        $this->assertSame('Rahim Uddin', $res->json('0.name'));
        $this->assertSame(3, $res->json('0.visits'));
    }

    public function test_lookup_matches_regardless_of_phone_format(): void
    {
        $this->existingGuest('01712-345678');

        foreach (['+8801712345678', '8801712345678', '01712345678', '01712 345678'] as $variant) {
            $this->assertSame(
                'Rahim Uddin',
                $this->lookup($variant)->assertOk()->json('0.name'),
                "Format $variant should find the same guest."
            );
        }
    }

    public function test_an_unknown_number_returns_nothing(): void
    {
        $this->existingGuest();

        $this->lookup('01999000111')->assertOk()->assertJsonCount(0);
    }

    public function test_a_too_short_number_is_ignored(): void
    {
        $this->existingGuest();

        // Avoids firing a broad LIKE on every keystroke.
        $this->lookup('017')->assertOk()->assertJsonCount(0);
    }

    public function test_lookup_offers_a_way_to_log_the_arrival(): void
    {
        $guest = $this->existingGuest();

        $res = $this->lookup('01712345678')->assertOk();

        $this->assertSame(route('visits.store', $guest), $res->json('0.arrive_url'));
        $this->assertSame(route('clients.show', $guest), $res->json('0.url'));
    }

    public function test_the_offered_arrival_link_actually_logs_a_visit(): void
    {
        $guest = $this->existingGuest();
        $before = $guest->visits()->count();

        $this->actingAs($this->user)->post(route('visits.store', $guest))->assertRedirect();

        $this->assertSame($before + 1, $guest->visits()->count());
        // ...and they now show under Today rather than as a new record.
        $this->assertSame(1, Client::visitedOn(today())->count());
        $this->assertSame(1, Client::count(), 'No second record should have been created.');
    }

    public function test_guests_are_ranked_by_how_often_they_come(): void
    {
        // Two people on the same office line — the regular should lead.
        $rare = Client::create([
            'name' => 'Occasional Caller', 'phone' => '029887766',
            'user_id' => $this->user->id, 'intake_at' => now(),
        ]);
        $rare->visits()->create(['visit_date' => today()]);

        $regular = Client::create([
            'name' => 'Frequent Caller', 'phone' => '029887766',
            'user_id' => $this->user->id, 'intake_at' => now(),
        ]);
        foreach (range(1, 5) as $d) {
            $regular->visits()->create(['visit_date' => today()->subDays($d)]);
        }

        $this->assertSame('Frequent Caller', $this->lookup('029887766')->assertOk()->json('0.name'));
    }

    public function test_the_check_never_blocks_a_genuine_new_guest(): void
    {
        $this->existingGuest();

        // Same household, same phone, different person — still allowed.
        $this->actingAs($this->user)->post(route('clients.store'), [
            'name'  => 'Karim Uddin',
            'phone' => '01712345678',
        ])->assertRedirect();

        $this->assertSame(2, Client::count());
    }

    public function test_the_new_entry_form_carries_the_check(): void
    {
        $this->actingAs($this->user)->get(route('clients.create'))
            ->assertOk()
            ->assertSee('This number is already on file')
            ->assertSee('clients-lookup', false);
    }

    public function test_lookup_requires_authentication(): void
    {
        $this->existingGuest();

        $this->get(route('clients.lookup', ['phone' => '01712345678']))
            ->assertRedirect(route('login'));
    }
}
