<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Employee;
use App\Models\Visit;
use Illuminate\Http\Request;

/**
 * The front-desk arrival flow: request → decision → check in → check out.
 */
class VisitController extends Controller
{
    /**
     * Today's arrivals and who is currently in the building.
     * This is the page the front desk keeps open.
     */
    public function index(Request $req)
    {
        $date = $req->get('date') ? \Carbon\Carbon::parse($req->get('date')) : today();

        $base = Visit::with(['client', 'host', 'requestedBy', 'currentCardIssue.idCard'])->forDate($date);

        $visits = (clone $base)
            ->orderByRaw("CASE status
                WHEN '" . Visit::CHECKED_IN . "' THEN 0
                WHEN '" . Visit::PENDING . "'    THEN 1
                WHEN '" . Visit::APPROVED . "'   THEN 2
                ELSE 3 END")
            ->orderByDesc('check_in_at')
            ->orderByDesc('id')
            ->get();

        $inBuilding = (clone $base)->inBuilding()->count();
        $pending    = (clone $base)->pending()->count();

        // Badges the front desk can hand out right now.
        $availableCards = \App\Models\IdCard::available()
            ->orderByRaw('category, LENGTH(card_number), card_number')
            ->get(['id', 'card_number', 'category']);

        return view('visits.index', compact('visits', 'date', 'inBuilding', 'pending', 'availableCards'));
    }

    /**
     * Log an arrival. A guest with a stakeholder host starts as pending so
     * that host can accept or reject; everyone else is admitted straight away.
     */
    public function store(Request $req, Client $client)
    {
        $data = $req->validate([
            'host_id'            => 'nullable|exists:employees,id',
            'visiting_person'    => 'nullable|string|max:200',
            'purpose'            => 'nullable|string|max:300',
            'organization'       => 'nullable|string|max:200',
            'accompanying_count' => 'nullable|integer|min:0|max:99',
            'is_walk_in'         => 'nullable|boolean',
        ]);

        // validate() omits keys that were not submitted at all, so every read
        // here has to tolerate a missing key.
        $hostId   = $data['host_id'] ?? null;
        $host     = $hostId ? Employee::find($hostId) : null;
        $isWalkIn = (bool) ($data['is_walk_in'] ?? false) || (! $host && blank($data['visiting_person'] ?? null));

        // "Arriving now" is one tap and sits on three screens, so a double
        // click used to log the same person twice and inflate their visit
        // count. A genuine second visit in one day is still allowed — but only
        // once they have been checked out again.
        $open = Visit::where('client_id', $client->id)
            ->whereDate('visit_date', today())
            ->whereNull('check_out_at')
            ->where('status', '!=', Visit::REJECTED)
            ->first();

        if ($open) {
            return back()->with('info', $open->check_in_at
                ? "{$client->name} is already checked in."
                : "{$client->name} is already logged as arriving today.");
        }

        $visit = Visit::create([
            'client_id'          => $client->id,
            'host_id'            => $host?->id,
            'host_name_raw'      => $data['visiting_person'] ?? $host?->full_label,
            'purpose'            => $data['purpose'] ?? ($isWalkIn ? ClientController::VISITOR : null),
            'organization'       => $data['organization'] ?? null,
            'accompanying_count' => $data['accompanying_count'] ?? 0,
            'is_walk_in'         => $isWalkIn,
            'visit_date'         => today(),
            'requested_by'       => auth()->id(),
            'created_by'         => auth()->id(),
            // Only a stakeholder gets a say. Anyone else's guest is simply logged.
            'status'             => $host?->is_stakeholder ? Visit::PENDING : Visit::APPROVED,
        ]);

        return back()->with('success', $visit->isPending()
            ? "Request sent to {$host->name}. You can check the guest in without waiting if needed."
            : 'Visit logged.');
    }

    /** Host accepts. */
    public function approve(Request $req, Visit $visit)
    {
        $this->authorizeDecision($visit);

        $visit->update([
            'status'          => $visit->check_in_at ? Visit::CHECKED_IN : Visit::APPROVED,
            'decided_by'      => auth()->id(),
            'decided_at'      => now(),
            'decision_reason' => $req->get('reason'),
        ]);

        return back()->with('success', "Approved {$visit->client->name}.");
    }

    /**
     * Host declines. The record is kept rather than deleted — it is the only
     * evidence the person came, which matters for the blacklist later.
     */
    public function reject(Request $req, Visit $visit)
    {
        $this->authorizeDecision($visit);

        // Declining someone already at the desk used to leave them marked
        // rejected with check_in_at still set and no check-out — so they
        // dropped off "In the building" while physically inside it.
        if ($visit->check_in_at && ! $visit->check_out_at) {
            return back()->with('error',
                "{$visit->client->name} is already in the building. Check them out instead of declining.");
        }

        $data = $req->validate(['reason' => 'nullable|string|max:500']);

        $visit->update([
            'status'          => Visit::REJECTED,
            'decided_by'      => auth()->id(),
            'decided_at'      => now(),
            'decision_reason' => $data['reason'] ?? null,
        ]);

        return back()->with('info', "Declined {$visit->client->name}. The record is kept.");
    }

    /**
     * Check a guest in. Stamped at the moment of the click.
     *
     * If the host has not answered yet the front desk can still admit them —
     * a guest should not be left standing at reception — but the override and
     * its reason are recorded.
     */
    public function checkIn(Request $req, Visit $visit)
    {
        if ($visit->check_in_at) {
            return back()->with('info', "{$visit->client->name} is already checked in.");
        }

        if ($visit->status === Visit::REJECTED) {
            return back()->with('error', 'This visit was declined by the host.');
        }

        // The check-in time is stamped now(), so admitting someone against a
        // back-dated row would record an arrival time days from its visit date.
        if (! $visit->visit_date->isToday()) {
            return back()->with('error',
                'That arrival is dated ' . $visit->visit_date->format('d M Y')
                . '. Log a new arrival for today instead.');
        }

        $data = $req->validate(['override_reason' => 'nullable|string|max:500']);

        $update = [
            'status'        => Visit::CHECKED_IN,
            'check_in_at'   => now(),
            'checked_in_by' => auth()->id(),
        ];

        if ($visit->isPending()) {
            $update['override_reason'] = $data['override_reason'] ?? null
                ?: 'Admitted before host responded';
            $update['overridden_by']   = auth()->id();
        }

        $visit->update($update);

        return back()->with('success', "{$visit->client->name} checked in"
            . ($visit->wasOverridden() ? ' (host had not responded yet).' : '.'));
    }

    /** Check a guest out. Any signed-in user can do this. */
    public function checkOut(Request $req, Visit $visit)
    {
        if (! $visit->check_in_at) {
            return back()->with('error', 'That guest has not been checked in.');
        }

        if ($visit->check_out_at) {
            return back()->with('info', "{$visit->client->name} is already checked out.");
        }

        // A supplied time has to sit between the check-in and now, or the
        // record reads as a negative or future stay.
        $data = $req->validate([
            'check_out_at' => [
                'nullable', 'date',
                'after_or_equal:' . $visit->check_in_at->toDateTimeString(),
                'before_or_equal:' . now()->toDateTimeString(),
            ],
        ], [
            'check_out_at.after_or_equal'  => 'A check-out cannot be earlier than the check-in.',
            'check_out_at.before_or_equal' => 'A check-out cannot be in the future.',
        ]);

        $visit->update([
            'status'         => Visit::CHECKED_OUT,
            'check_out_at'   => $data['check_out_at'] ?? now(),
            'checked_out_by' => auth()->id(),
        ]);

        return back()->with('success', "{$visit->client->name} checked out after {$visit->dwellForHumans()}.");
    }

    /**
     * Only the host themselves, or an admin, may decide a request.
     * A stakeholder's queue is theirs.
     */
    private function authorizeDecision(Visit $visit): void
    {
        $user = auth()->user();

        if ($user->isAdmin()) {
            return;
        }

        $employee = Employee::where('user_id', $user->id)->first();

        if (! $employee || $visit->host_id !== $employee->id) {
            abort(403, 'Only the host or an admin can decide this request.');
        }
    }
}
