<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Visit;
use Illuminate\Http\Request;

/**
 * The regulars channel.
 *
 * People who come in constantly shouldn't be re-typed every time. This lists
 * them with a one-tap arrival, which is the whole point — the front desk sees
 * a familiar face, taps once, and the visit is logged.
 */
class RegularController extends Controller
{
    public function index(Request $req)
    {
        [$threshold, $days] = Client::regularThreshold();

        $filter = $req->get('type', 'all');

        $clients = Client::regulars()
            ->when($filter === 'tagged',     fn ($q) => $q->where('is_regular', true))
            ->when($filter === 'frequent',   fn ($q) => $q->where('is_regular', false))
            ->withCount('visits')
            ->withMax('visits', 'visit_date')
            ->with('host')
            ->orderByDesc('recent_visits_count')
            ->orderByDesc('visits_count')
            ->paginate(30)->withQueryString();

        // Who is already in today, so the button doesn't offer a second
        // arrival — keyed by today's visit id (not just a plain list of
        // client ids) so the screen can also offer to undo that exact visit,
        // e.g. an accidental tap on the wrong person. Ascending + keyBy
        // keeps the latest visit if someone genuinely has two today.
        $todaysVisits = Visit::whereDate('visit_date', today())
            ->orderBy('id')
            ->get(['id', 'client_id'])
            ->keyBy('client_id');

        return view('regulars.index', compact('clients', 'threshold', 'days', 'filter', 'todaysVisits'));
    }

    /** Mark someone a regular by hand. */
    public function tag(Client $client)
    {
        $client->update([
            'is_regular'        => true,
            'regular_tagged_by' => auth()->id(),
            'regular_tagged_at' => now(),
        ]);

        return back()->with('success', "{$client->name} tagged as a regular.");
    }

    /**
     * Remove the manual tag.
     *
     * If they still meet the automatic rule they stay on the list — the tag
     * and the frequency rule are separate reasons for being there.
     */
    public function untag(Client $client)
    {
        $client->update([
            'is_regular'        => false,
            'regular_tagged_by' => null,
            'regular_tagged_at' => null,
        ]);

        $message = $client->fresh()->isAutoRegular()
            ? "{$client->name} is no longer tagged, but still counts as a regular by visit frequency."
            : "{$client->name} removed from regulars.";

        return back()->with('info', $message);
    }
}
