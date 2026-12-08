<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\IdCard;
use App\Models\IdCardIssue;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Visitor badge tracking.
 *
 * Guiding rule from the front desk: a guest is never held up over a card. If
 * one isn't handed back it simply stays visible with the name of whoever took
 * it — nothing is blocked and nothing is auto-written-off.
 */
class IdCardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $frontDesk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin     = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->frontDesk = User::factory()->create(['role' => 'staff', 'is_active' => true]);
    }

    private function checkedInVisit(string $name = 'Card Guest'): Visit
    {
        $client = Client::create([
            'name' => $name, 'user_id' => $this->frontDesk->id, 'intake_at' => now(),
        ]);

        return Visit::create([
            'client_id'   => $client->id,
            'status'      => Visit::CHECKED_IN,
            'visit_date'  => today(),
            'check_in_at' => now(),
        ]);
    }

    // ── Inventory ───────────────────────────────────────────────────────

    public function test_a_range_registers_the_whole_set(): void
    {
        $this->actingAs($this->admin)->post(route('id-cards.store'), [
            'card_number' => '001',
            'range_to'    => '050',
        ])->assertRedirect();

        $this->assertSame(50, IdCard::count());
        // Leading zeros must survive — the badges are printed that way.
        $this->assertDatabaseHas('id_cards', ['card_number' => '001']);
        $this->assertDatabaseHas('id_cards', ['card_number' => '050']);
        $this->assertDatabaseMissing('id_cards', ['card_number' => '1']);
    }

    public function test_a_single_card_can_be_registered(): void
    {
        $this->actingAs($this->admin)->post(route('id-cards.store'), ['card_number' => 'VIP-01']);

        $this->assertSame(1, IdCard::count());
        $this->assertDatabaseHas('id_cards', ['card_number' => 'VIP-01']);
    }

    public function test_registering_again_skips_existing_numbers(): void
    {
        IdCard::create(['card_number' => '003']);

        $this->actingAs($this->admin)->post(route('id-cards.store'), [
            'card_number' => '001', 'range_to' => '005',
        ]);

        // 001–005 minus the one already there.
        $this->assertSame(5, IdCard::count());
        $this->assertSame(1, IdCard::where('card_number', '003')->count());
    }

    public function test_a_reversed_range_still_works(): void
    {
        $this->actingAs($this->admin)->post(route('id-cards.store'), [
            'card_number' => '010', 'range_to' => '006',
        ]);

        $this->assertSame(5, IdCard::count());
    }

    public function test_a_huge_range_is_capped(): void
    {
        // A typo like 1–999999 must not try to write a million rows.
        $this->actingAs($this->admin)->post(route('id-cards.store'), [
            'card_number' => '1', 'range_to' => '999999',
        ]);

        $this->assertSame(500, IdCard::count());
    }

    // ── Issue and return ────────────────────────────────────────────────

    public function test_issuing_a_card_records_who_holds_it(): void
    {
        $card  = IdCard::create(['card_number' => '007']);
        $visit = $this->checkedInVisit('Badge Holder');

        $this->actingAs($this->frontDesk)
            ->post(route('id-cards.issue', $visit), ['id_card_id' => $card->id])
            ->assertRedirect();

        $card->refresh();
        $this->assertTrue($card->isOut());
        $this->assertFalse($card->isAvailable());
        $this->assertSame('Badge Holder', $card->currentIssue->holderName());
        $this->assertSame($this->frontDesk->id, $card->currentIssue->issued_by);
    }

    public function test_a_card_that_is_out_cannot_be_issued_again(): void
    {
        $card   = IdCard::create(['card_number' => '008']);
        $first  = $this->checkedInVisit('First Guest');
        $second = $this->checkedInVisit('Second Guest');

        $this->actingAs($this->frontDesk)->post(route('id-cards.issue', $first), ['id_card_id' => $card->id]);
        $this->actingAs($this->frontDesk)->post(route('id-cards.issue', $second), ['id_card_id' => $card->id]);

        $this->assertSame(1, IdCardIssue::where('id_card_id', $card->id)->count());
        $this->assertSame('First Guest', $card->fresh()->currentIssue->holderName());
    }

    public function test_a_guest_cannot_hold_two_cards_at_once(): void
    {
        $a = IdCard::create(['card_number' => '011']);
        $b = IdCard::create(['card_number' => '012']);
        $visit = $this->checkedInVisit();

        $this->actingAs($this->frontDesk)->post(route('id-cards.issue', $visit), ['id_card_id' => $a->id]);
        $this->actingAs($this->frontDesk)->post(route('id-cards.issue', $visit), ['id_card_id' => $b->id]);

        $this->assertTrue($a->fresh()->isOut());
        $this->assertFalse($b->fresh()->isOut());
    }

    public function test_marking_returned_frees_the_card(): void
    {
        $card  = IdCard::create(['card_number' => '009']);
        $visit = $this->checkedInVisit();
        $this->actingAs($this->frontDesk)->post(route('id-cards.issue', $visit), ['id_card_id' => $card->id]);

        $issue = $card->fresh()->currentIssue;

        $this->actingAs($this->frontDesk)->patch(route('id-cards.return', $issue))->assertRedirect();

        $card->refresh();
        $this->assertFalse($card->isOut());
        $this->assertTrue($card->isAvailable());
        $this->assertNotNull($issue->fresh()->returned_at);
        $this->assertSame($this->frontDesk->id, $issue->fresh()->returned_by);
    }

    public function test_the_same_card_can_go_out_again_after_return(): void
    {
        $card = IdCard::create(['card_number' => '013']);
        $a    = $this->checkedInVisit('Morning Guest');
        $b    = $this->checkedInVisit('Afternoon Guest');

        $this->actingAs($this->frontDesk)->post(route('id-cards.issue', $a), ['id_card_id' => $card->id]);
        $this->actingAs($this->frontDesk)->patch(route('id-cards.return', $card->fresh()->currentIssue));
        $this->actingAs($this->frontDesk)->post(route('id-cards.issue', $b), ['id_card_id' => $card->id]);

        $this->assertSame('Afternoon Guest', $card->fresh()->currentIssue->holderName());
        $this->assertSame(2, IdCardIssue::where('id_card_id', $card->id)->count());
    }

    // ── Never hold the guest up ─────────────────────────────────────────

    public function test_check_out_is_never_blocked_by_an_unreturned_card(): void
    {
        $card  = IdCard::create(['card_number' => '021']);
        $visit = $this->checkedInVisit('Forgetful Guest');
        $this->actingAs($this->frontDesk)->post(route('id-cards.issue', $visit), ['id_card_id' => $card->id]);

        $this->actingAs($this->frontDesk)->patch(route('visits.checkOut', $visit))->assertRedirect();

        // Guest leaves...
        $this->assertSame(Visit::CHECKED_OUT, $visit->fresh()->status);
        // ...and the card is still out, with their name on it.
        $this->assertTrue($card->fresh()->isOut());
        $this->assertSame('Forgetful Guest', $card->fresh()->currentIssue->holderName());
    }

    public function test_a_card_left_from_yesterday_shows_on_the_chase_list(): void
    {
        $card  = IdCard::create(['card_number' => '022']);
        $visit = $this->checkedInVisit('Yesterdays Guest');

        IdCardIssue::create([
            'id_card_id' => $card->id,
            'visit_id'   => $visit->id,
            'issued_at'  => now()->subDays(2),
        ]);

        $this->actingAs($this->frontDesk)->get(route('id-cards.index'))
            ->assertOk()
            ->assertSee('Not returned from an earlier day')
            ->assertSee('Yesterdays Guest');
    }

    // ── Lost and retired ────────────────────────────────────────────────

    public function test_marking_a_card_lost_closes_its_handover(): void
    {
        $card  = IdCard::create(['card_number' => '031']);
        $visit = $this->checkedInVisit();
        $this->actingAs($this->frontDesk)->post(route('id-cards.issue', $visit), ['id_card_id' => $card->id]);

        $this->actingAs($this->admin)
            ->patch(route('id-cards.status', $card), ['status' => IdCard::LOST])
            ->assertRedirect();

        $card->refresh();
        $this->assertSame(IdCard::LOST, $card->status);
        // It is gone, not pending return — so it drops off the "out" list.
        $this->assertFalse($card->isOut());
        $this->assertFalse($card->isAvailable());
        $this->assertSame(0, IdCard::out()->count());
    }

    public function test_a_lost_card_can_be_brought_back_into_use(): void
    {
        $card = IdCard::create(['card_number' => '032', 'status' => IdCard::LOST]);

        $this->actingAs($this->admin)->patch(route('id-cards.status', $card), ['status' => IdCard::ACTIVE]);

        $this->assertTrue($card->fresh()->isAvailable());
    }

    public function test_a_lost_card_is_not_offered_for_issue(): void
    {
        IdCard::create(['card_number' => '033', 'status' => IdCard::LOST]);
        IdCard::create(['card_number' => '034']);

        $this->assertSame(1, IdCard::available()->count());
        $this->assertSame('034', IdCard::available()->first()->card_number);
    }

    // ── Board ───────────────────────────────────────────────────────────

    public function test_board_filters_by_state(): void
    {
        $out       = IdCard::create(['card_number' => '041']);
        IdCard::create(['card_number' => '042']);
        $visit     = $this->checkedInVisit('Holder');
        $this->actingAs($this->frontDesk)->post(route('id-cards.issue', $visit), ['id_card_id' => $out->id]);

        $this->actingAs($this->frontDesk)->get(route('id-cards.index', ['status' => 'out']))
            ->assertOk()->assertSee('041')->assertDontSee('042');

        $this->actingAs($this->frontDesk)->get(route('id-cards.index', ['status' => 'available']))
            ->assertOk()->assertSee('042')->assertDontSee('041');
    }

    public function test_only_admin_can_remove_a_card_from_inventory(): void
    {
        $card = IdCard::create(['card_number' => '051']);

        $this->actingAs($this->frontDesk)->delete(route('id-cards.destroy', $card))->assertForbidden();
        $this->assertDatabaseHas('id_cards', ['id' => $card->id, 'deleted_at' => null]);

        $this->actingAs($this->admin)->delete(route('id-cards.destroy', $card))->assertRedirect();
        $this->assertSoftDeleted('id_cards', ['id' => $card->id]);
    }

    public function test_removing_a_card_keeps_its_handover_history(): void
    {
        $card  = IdCard::create(['card_number' => '052']);
        $visit = $this->checkedInVisit();
        $this->actingAs($this->frontDesk)->post(route('id-cards.issue', $visit), ['id_card_id' => $card->id]);

        $this->actingAs($this->admin)->delete(route('id-cards.destroy', $card));

        // Soft delete only — who held what is still on record.
        $this->assertSame(1, IdCardIssue::where('id_card_id', $card->id)->count());
    }

    // ── Assigning a card on the guest forms ─────────────────────────────

    public function test_new_entry_form_can_hand_out_a_card(): void
    {
        $card = IdCard::create(['card_number' => '071']);

        $this->actingAs($this->frontDesk)->post(route('clients.store'), [
            'name'       => 'One Form Guest',
            'id_card_id' => $card->id,
        ])->assertRedirect();

        $client = Client::where('name', 'One Form Guest')->firstOrFail();
        $visit  = $client->visits()->firstOrFail();

        $this->assertTrue($card->fresh()->isOut());
        $this->assertSame($visit->id, $card->fresh()->currentIssue->visit_id);
        $this->assertSame('One Form Guest', $card->fresh()->currentIssue->holderName());
    }

    public function test_new_entry_without_a_card_is_fine(): void
    {
        IdCard::create(['card_number' => '072']);

        $this->actingAs($this->frontDesk)->post(route('clients.store'), ['name' => 'No Badge Guest'])
            ->assertRedirect();

        $this->assertSame(0, IdCardIssue::count());
        $this->assertSame(1, Client::where('name', 'No Badge Guest')->count());
    }

    public function test_log_visit_form_can_hand_out_a_card(): void
    {
        $card   = IdCard::create(['card_number' => '073']);
        $client = Client::create([
            'name' => 'Returning Guest', 'user_id' => $this->frontDesk->id, 'intake_at' => now(),
        ]);

        $this->actingAs($this->frontDesk)->post("/clients/{$client->id}/visits", [
            'meeting_purpose' => 'Second meeting',
            'id_card_id'      => $card->id,
        ])->assertRedirect();

        $this->assertTrue($card->fresh()->isOut());
        $this->assertSame('Returning Guest', $card->fresh()->currentIssue->holderName());
    }

    public function test_a_backdated_visit_does_not_hand_out_a_card(): void
    {
        $card   = IdCard::create(['card_number' => '074']);
        $client = Client::create([
            'name' => 'Historic Guest', 'user_id' => $this->frontDesk->id, 'intake_at' => now(),
        ]);

        // Logging something that happened last week shouldn't put a badge out.
        $this->actingAs($this->frontDesk)->post("/clients/{$client->id}/visits", [
            'visit_date'      => today()->subDays(7)->toDateString(),
            'meeting_purpose' => 'Note from last week',
            'id_card_id'      => $card->id,
        ])->assertRedirect();

        $this->assertFalse($card->fresh()->isOut());
    }

    public function test_a_card_clash_never_blocks_saving_the_guest(): void
    {
        $card  = IdCard::create(['card_number' => '075']);
        $taken = $this->checkedInVisit('Already Holding');
        $this->actingAs($this->frontDesk)->post(route('id-cards.issue', $taken), ['id_card_id' => $card->id]);

        // Someone picks the same card on the New Entry form a moment later.
        $this->actingAs($this->frontDesk)->post(route('clients.store'), [
            'name'       => 'Unlucky Guest',
            'id_card_id' => $card->id,
        ])->assertRedirect();

        // The guest is still logged; the card just stays with the first holder.
        $this->assertSame(1, Client::where('name', 'Unlucky Guest')->count());
        $this->assertSame('Already Holding', $card->fresh()->currentIssue->holderName());
        $this->assertSame(1, IdCardIssue::where('id_card_id', $card->id)->count());
    }

    public function test_both_guest_forms_show_the_card_picker(): void
    {
        IdCard::create(['card_number' => '076']);
        $client = Client::create([
            'name' => 'Picker Guest', 'user_id' => $this->frontDesk->id, 'intake_at' => now(),
        ]);

        foreach ([route('clients.create'), route('clients.show', $client)] as $url) {
            $this->actingAs($this->frontDesk)->get($url)
                ->assertOk()
                ->assertSee('name="id_card_id"', false)
                ->assertSee('Card 076');
        }
    }

    public function test_picker_explains_itself_when_no_cards_are_free(): void
    {
        $card  = IdCard::create(['card_number' => '077']);
        $visit = $this->checkedInVisit('Has The Only Card');
        $this->actingAs($this->frontDesk)->post(route('id-cards.issue', $visit), ['id_card_id' => $card->id]);

        $this->actingAs($this->frontDesk)->get(route('clients.create'))
            ->assertOk()
            ->assertSee("they're all out", false);
    }

    public function test_attendance_offers_a_card_to_a_checked_in_guest(): void
    {
        IdCard::create(['card_number' => '061']);
        $this->checkedInVisit('Needs A Badge');

        $this->actingAs($this->frontDesk)->get(route('visits.index'))
            ->assertOk()
            ->assertSee('Needs A Badge')
            ->assertSee('061');
    }
}
