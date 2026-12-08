<?php

namespace App\Http\Controllers;

use App\Models\IdCard;
use App\Models\IdCardIssue;
use App\Models\Visit;
use Illuminate\Http\Request;

/**
 * Visitor badge tracking — the board showing who holds which card, and the
 * issue/return actions behind it.
 *
 * A guest is never held up over a badge. Check-out does not touch the card;
 * if it hasn't come back it simply stays on the "still out" list with the
 * name of whoever took it.
 */
class IdCardController extends Controller
{
    /** The card board. */
    public function index(Request $req)
    {
        $filter   = $req->get('status', 'all');
        $category = $req->get('category');

        if (! array_key_exists((string) $category, IdCard::CATEGORIES)) {
            $category = null;
        }

        $cards = IdCard::with(['currentIssue.visit.client', 'currentIssue.issuedBy'])
            ->ofCategory($category)
            ->when($filter === 'out',       fn ($q) => $q->out())
            ->when($filter === 'available', fn ($q) => $q->available())
            ->when($filter === 'lost',      fn ($q) => $q->where('status', IdCard::LOST))
            ->orderByRaw('category, LENGTH(card_number), card_number')
            ->get();

        // Counted per series — a total across both hides the shortage that
        // actually matters at the desk. The series UI only appears once more
        // than one series is actually stocked; with visitor badges alone the
        // board looks exactly as it did before.
        $stock       = IdCard::stockBySeries();
        $multiSeries = count(array_filter($stock, fn ($s) => $s['total'] > 0)) > 1;

        $outCount       = IdCard::ofCategory($category)->out()->count();
        $availableCount = IdCard::ofCategory($category)->available()->count();
        $lostCount      = IdCard::ofCategory($category)->where('status', IdCard::LOST)->count();

        // Anything still out from a day before today — the end-of-day chase list.
        $overdue = IdCardIssue::with(['idCard', 'visit.client'])
            ->whereNull('returned_at')
            ->whereDate('issued_at', '<', today())
            ->orderBy('issued_at')
            ->get();

        return view('id-cards.index', compact(
            'cards', 'filter', 'category', 'stock', 'multiSeries',
            'outCount', 'availableCount', 'lostCount', 'overdue'
        ));
    }

    /** Hand a card to a guest. */
    public function issue(Request $req, Visit $visit)
    {
        $data = $req->validate(['id_card_id' => 'required|exists:id_cards,id']);

        $card = IdCard::findOrFail($data['id_card_id']);

        if (! $card->isAvailable()) {
            return back()->with('error', $card->isOut()
                ? "Card {$card->card_number} is already out with {$card->currentIssue->holderName()}."
                : "Card {$card->card_number} is marked {$card->statusLabel()}.");
        }

        // One badge at a time per visit — swapping means returning the old one.
        if ($visit->currentCardIssue) {
            return back()->with('error', "{$visit->client->name} already has card {$visit->currentCardIssue->idCard->card_number}.");
        }

        $card->issueTo($visit);

        return back()->with('success', "Card {$card->card_number} issued to {$visit->client->name}.");
    }

    /** Mark a card as handed back. This is the ✓ on the board. */
    public function returnCard(IdCardIssue $issue)
    {
        if (! $issue->isOut()) {
            return back()->with('info', 'That card is already marked returned.');
        }

        $issue->update([
            'returned_at' => now(),
            'returned_by' => auth()->id(),
        ]);

        return back()->with('success', "Card {$issue->idCard->card_number} returned.");
    }

    // ── The inventory ────────────────────────────────────────────────────
    //
    // Registering new stock is open to any signed-in staff — reversed
    // 2026-08-09 from the earlier "admin pre-registers" rule, on explicit
    // instruction. Removing a card from the inventory (destroy(), below)
    // stays admin-only: that is a more consequential action than adding
    // stock and wasn't part of the same instruction.

    public function create()
    {
        return view('id-cards.create');
    }

    /**
     * Register cards. Accepts a single number or a range, so a set of badges
     * can be entered in one go rather than fifty times.
     */
    public function store(Request $req)
    {
        $data = $req->validate([
            'card_number' => 'required|string|max:50',
            'range_to'    => 'nullable|string|max:50',
            'notes'       => 'nullable|string|max:200',
            // Optional: anything registered without a series is visitor stock,
            // which is what every existing caller means.
            'category'    => 'nullable|in:' . implode(',', array_keys(IdCard::CATEGORIES)),
        ]);

        $data['category'] = $data['category'] ?? IdCard::VISITOR;

        $numbers = IdCard::expandRange($data['card_number'], $data['range_to'] ?? null);

        $created = 0;
        $skipped = [];

        foreach ($numbers as $number) {
            if (IdCard::withTrashed()->where('card_number', $number)->exists()) {
                $skipped[] = $number;
                continue;
            }

            IdCard::create([
                'card_number' => $number,
                'category'    => $data['category'],
                'notes'       => $data['notes'] ?? null,
            ]);
            $created++;
        }

        $series  = IdCard::CATEGORIES[$data['category']];
        $message = $created === 1
            ? "1 {$series} card registered."
            : "$created {$series} cards registered.";

        if ($skipped) {
            $message .= ' Already on the list: ' . implode(', ', array_slice($skipped, 0, 10))
                . (count($skipped) > 10 ? ' and ' . (count($skipped) - 10) . ' more' : '') . '.';
        }

        return redirect()->route('id-cards.index', ['category' => $data['category']])
            ->with($created ? 'success' : 'info', $message);
    }

    /** Flag a card lost, retired, or bring it back into use. */
    public function updateStatus(Request $req, IdCard $card)
    {
        $data = $req->validate([
            'status' => 'required|in:' . implode(',', [IdCard::ACTIVE, IdCard::LOST, IdCard::RETIRED]),
        ]);

        // Marking a card lost closes its open handover, so it stops showing as
        // simply "out" — it is gone, not pending return.
        if ($data['status'] === IdCard::LOST && $card->currentIssue) {
            $card->currentIssue->update([
                'returned_at' => now(),
                'returned_by' => auth()->id(),
            ]);
        }

        $card->update(['status' => $data['status']]);

        return back()->with('info', "Card {$card->card_number} marked {$card->statusLabel()}.");
    }

    public function destroy(IdCard $card)
    {
        $this->requireAdmin();

        $number = $card->card_number;
        $card->delete(); // soft delete — the handover history stays readable

        return back()->with('info', "Card $number removed from the inventory.");
    }

    private function requireAdmin(): void
    {
        if (! auth()->user()->isAdmin()) {
            abort(403, 'Registering badges is an administrator task.');
        }
    }
}
