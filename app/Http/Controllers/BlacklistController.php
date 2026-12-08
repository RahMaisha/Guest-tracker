<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\Request;

/**
 * The watchlist channel.
 *
 * Any staff member can raise a flag the moment something happens at the desk.
 * It sits as `pending` until an admin confirms it, so reception can act
 * straight away without one person's judgement becoming permanent record.
 */
class BlacklistController extends Controller
{
    public function index(Request $req)
    {
        $status = $req->get('status', 'all');

        $clients = Client::flagged()
            ->when($status === 'pending',   fn ($q) => $q->where('blacklist_status', Client::FLAG_PENDING))
            ->when($status === 'confirmed', fn ($q) => $q->where('blacklist_status', Client::FLAG_CONFIRMED))
            ->with(['blacklistedBy', 'blacklistConfirmedBy'])
            ->withCount('visits')
            ->orderByRaw("CASE blacklist_status WHEN '" . Client::FLAG_PENDING . "' THEN 0 ELSE 1 END")
            ->orderByDesc('blacklisted_at')
            ->paginate(25)->withQueryString();

        $pendingCount   = Client::where('blacklist_status', Client::FLAG_PENDING)->count();
        $confirmedCount = Client::where('blacklist_status', Client::FLAG_CONFIRMED)->count();

        return view('blacklist.index', compact('clients', 'status', 'pendingCount', 'confirmedCount'));
    }

    /** Raise a flag. Any signed-in staff member may do this. */
    public function flag(Request $req, Client $client)
    {
        $data = $req->validate(['reason' => 'required|string|max:1000']);

        if ($client->isFlagged()) {
            return back()->with('info', "{$client->name} is already on the watchlist.");
        }

        $isAdmin = auth()->user()->isAdmin();

        $client->update([
            'blacklist_status'       => $isAdmin ? Client::FLAG_CONFIRMED : Client::FLAG_PENDING,
            'blacklist_reason'       => $data['reason'],
            'blacklisted_by'         => auth()->id(),
            'blacklisted_at'         => now(),
            // An admin flagging someone is itself the confirmation.
            'blacklist_confirmed_by' => $isAdmin ? auth()->id() : null,
            'blacklist_confirmed_at' => $isAdmin ? now() : null,
        ]);

        return back()->with('success', $isAdmin
            ? "{$client->name} added to the watchlist."
            : "{$client->name} flagged. An admin needs to confirm it.");
    }

    /**
     * Confirm a flag raised by staff.
     *
     * Open to any signed-in staff member as of 2026-08-09, on explicit
     * instruction — previously admin-only, which is what made the flag/confirm
     * split a genuine second check rather than a formality. With this open,
     * the same person can flag and immediately confirm their own entry.
     */
    public function confirm(Client $client)
    {
        $client->update([
            'blacklist_status'       => Client::FLAG_CONFIRMED,
            'blacklist_confirmed_by' => auth()->id(),
            'blacklist_confirmed_at' => now(),
        ]);

        return back()->with('success', "Watchlist entry for {$client->name} confirmed.");
    }

    /**
     * Clear the flag. Open to any staff member, same as confirm() — see that
     * method's note. The reason is kept on the record until overwritten, so
     * removing someone is not the same as erasing what happened.
     */
    public function clear(Client $client)
    {
        // Who raised it and when are kept alongside the reason. Wiping them
        // left half an audit trail: a reason on the record with nobody's name
        // against it. Only the active status is cleared.
        $client->update([
            'blacklist_status'       => null,
            'blacklist_confirmed_by' => null,
            'blacklist_confirmed_at' => null,
        ]);

        return back()->with('info', "{$client->name} removed from the watchlist.");
    }
}
