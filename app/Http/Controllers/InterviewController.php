<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Employee;
use App\Models\IdCard;
use App\Models\Visit;
use Illuminate\Http\Request;

/**
 * The interview channel.
 *
 * Candidates are logged as ordinary visits at the same desk, so nothing about
 * reception's routine changes. This screen is the other half of that deal:
 * the recruitment traffic pulled back out on its own, counted on its own, and
 * searchable by who came and which role they came for.
 */
class InterviewController extends Controller
{
    /** The breakdown is a summary, not a second list. */
    private const ROLE_SUMMARY_LIMIT = 12;

    public function index(Request $req)
    {
        $filter  = $req->get('period', 'month');
        $role    = trim((string) $req->get('role'));
        $company = trim((string) $req->get('company'));
        $search  = trim((string) $req->get('search'));

        $q = Visit::interviews()->with(['client', 'host', 'createdBy']);

        $this->applyPeriod($q, $filter);

        if ($role !== '') {
            $q->where('interview_role', $role);
        }

        if ($company !== '') {
            $q->where('organization', $company);
        }

        if ($search !== '') {
            $q->where(function ($sub) use ($search) {
                $sub->where('interview_role', 'like', "%{$search}%")
                    ->orWhere('organization', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($c) => $c
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('contact', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%"));
            });
        }

        $visits = $q->orderByDesc('visit_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('interviews.index', [
            'visits'  => $visits,
            'filter'  => $filter,
            'role'    => $role,
            'company' => $company,
            'search'  => $search,
            'stats'   => $this->stats(),
            'roles'   => $this->roles($filter, $company),
        ]);
    }

    /** Saturday–Friday, the office week, same as everywhere else. */
    private function applyPeriod($q, string $filter)
    {
        if ($filter === 'today') {
            $q->whereDate('visit_date', today());
        } elseif ($filter === 'week') {
            $q->whereDate('visit_date', '>=', now()->startOfWeek(\Carbon\CarbonInterface::SATURDAY)->toDateString())
              ->whereDate('visit_date', '<=', now()->endOfWeek(\Carbon\CarbonInterface::FRIDAY)->toDateString());
        } elseif ($filter === 'month') {
            $q->whereMonth('visit_date', now()->month)->whereYear('visit_date', now()->year);
        }

        return $q;
    }

    /** The short dashboard across the top. */
    private function stats(): array
    {
        $weekStart = now()->startOfWeek(\Carbon\CarbonInterface::SATURDAY)->toDateString();
        $weekEnd   = now()->endOfWeek(\Carbon\CarbonInterface::FRIDAY)->toDateString();

        return [
            'today' => Visit::interviews()->whereDate('visit_date', today())->count(),
            'week'  => Visit::interviews()
                ->whereDate('visit_date', '>=', $weekStart)
                ->whereDate('visit_date', '<=', $weekEnd)->count(),
            'month' => Visit::interviews()
                ->whereMonth('visit_date', now()->month)
                ->whereYear('visit_date', now()->year)->count(),
            'roles' => Visit::interviews()
                ->whereMonth('visit_date', now()->month)
                ->whereYear('visit_date', now()->year)
                ->whereNotNull('interview_role')
                ->distinct()->count('interview_role'),
        ];
    }

    /**
     * Candidates per role — the "how many for which role" figure.
     *
     * Follows the period the list is showing. It used to be all-time whatever
     * the filter said, so the breakdown disagreed with the tile above it and
     * with the rows below it.
     *
     * Capped: a long-running office accumulates roles indefinitely, and this
     * is a summary, not a second list.
     */
    private function roles(string $filter, string $company = '')
    {
        $q = $this->applyPeriod(Visit::interviews(), $filter)
            ->whereNotNull('interview_role')
            ->where('interview_role', '!=', '');

        // A company filter narrows the breakdown too, so browsing to one
        // company shows which of its roles have candidates, not every role
        // the office has ever hired for.
        if ($company !== '') {
            $q->where('organization', $company);
        }

        return $q->selectRaw('interview_role, count(*) as candidates')
            ->selectRaw('max(visit_date) as last_seen')
            ->groupBy('interview_role')
            ->orderByDesc('candidates')
            ->orderBy('interview_role')
            ->limit(self::ROLE_SUMMARY_LIMIT)
            ->get();
    }

    /** The short "log a candidate" form, reached from the channel itself. */
    public function create()
    {
        return view('interviews.create', [
            'roles'          => $this->knownRoles(),
            'availableCards' => IdCard::available()
                ->orderByRaw('category, LENGTH(card_number), card_number')
                ->get(['id', 'card_number', 'category']),
        ]);
    }

    /**
     * Log a candidate in one step.
     *
     * A candidate is usually new, so this creates the guest record and the
     * interview visit together — reception should not have to build a record
     * first and then come back to tag it. If the phone number is already on
     * file the existing record is reused instead, so repeat candidates and
     * people who have visited before don't turn into duplicates.
     */
    public function store(Request $req)
    {
        $data = $req->validate([
            'name'            => 'required|string|max:200',
            'phone'           => 'nullable|string|max:50',
            'interview_role'  => 'required|string|max:200',
            'visiting_person' => 'nullable|string|max:200',
            'host_id'         => 'nullable|exists:employees,id',
            'visit_date'      => 'nullable|date',
            'meeting_notes'   => 'nullable|string',
            'id_card_id'      => 'nullable|exists:id_cards,id',
            // Which group company the role is for — not the candidate's own
            // employer. Same field visits already use for a regular guest.
            'organization'    => 'nullable|string|max:200',
        ]);

        $visitDate = isset($data['visit_date'])
            ? \Carbon\Carbon::parse($data['visit_date'])->toDateString()
            : today()->toDateString();

        // The form is a full page POST, so a double click posts twice. This
        // has to run BEFORE the candidate is resolved: a phoneless candidate
        // gets a brand-new Client from findOrCreateCandidate() every time
        // (there is nothing to match them against), so checking that fresh
        // client's own visits — which are always empty — never caught a
        // repeat click. Every double-click for a phoneless candidate quietly
        // created two guest records and two interviews.
        if ($existing = $this->findOpenDuplicate($data, $visitDate)) {
            return redirect()->route('interviews.index')
                ->with('info', "{$existing->client->name} is already logged for "
                    . ($existing->interview_role ?: 'an interview') . ' on that date.');
        }

        $client = $this->findOrCreateCandidate($data);

        $isToday  = $visitDate === today()->toDateString();
        $isFuture = $visitDate > today()->toDateString();

        $host = ! empty($data['host_id']) ? Employee::find($data['host_id']) : null;

        $visit = $client->visits()->create([
            'host_id'        => $host?->id,
            'host_name_raw'  => $data['visiting_person'] ?? $host?->full_label,
            'visit_date'     => $visitDate,
            // Booked for a later day is expected, not present; today means they
            // are at the desk now; a past date is a historic record.
            //
            // Note the deliberate difference from VisitController::store: a
            // guest arriving for a stakeholder is parked as PENDING for that
            // person to accept. An interview is not a request for an audience
            // — HR has already scheduled it — so it is never held for approval,
            // even when the interviewer is a stakeholder.
            'status'         => $isFuture ? Visit::APPROVED : ($isToday ? Visit::CHECKED_IN : Visit::COMPLETED),
            'check_in_at'    => $isToday ? now() : null,
            'checked_in_by'  => $isToday ? auth()->id() : null,
            'visit_type'     => Visit::TYPE_INTERVIEW,
            'interview_role' => $data['interview_role'],
            'meeting_notes'  => $data['meeting_notes'] ?? null,
            'organization'   => $data['organization'] ?? null,
            'purpose'        => 'Interview — ' . $data['interview_role'],
            'requested_by'   => auth()->id(),
            'created_by'     => auth()->id(),
        ]);

        if (! empty($data['id_card_id'])) {
            IdCard::find($data['id_card_id'])?->issueTo($visit);
        }

        $message = "{$client->name} logged for {$data['interview_role']}.";

        if ($client->wasRecentlyCreated === false) {
            $message .= ' Added to their existing record.';
        }

        if ($client->isFlagged()) {
            return redirect()->route('interviews.index')
                ->with('error', $message . ' This person is on the watchlist — '
                    . ($client->blacklist_reason ?: 'no reason recorded') . '.');
        }

        return redirect()->route('interviews.index')->with('success', $message);
    }

    /**
     * An interview for this person, this role, this date, still open.
     *
     * Matched by phone when one was given — the same rule
     * findOrCreateCandidate() uses, so the two agree on who "this person" is.
     * With no phone, falls back to an exact (trimmed, case-insensitive) name
     * match: a coarser test, but the alternative is no duplicate protection at
     * all for anyone who didn't give a number.
     */
    private function findOpenDuplicate(array $data, string $visitDate): ?Visit
    {
        $q = Visit::interviews()
            ->whereDate('visit_date', $visitDate)
            ->whereNull('check_out_at')
            ->where('interview_role', $data['interview_role'] ?? null);

        if (! empty($data['phone']) && $digits = Client::normalizePhone($data['phone'])) {
            if (strlen($digits) < 10) {
                return null; // too short to trust — see Client::findByExactPhone
            }
            $q->whereHas('client', fn ($c) => $c->where('phone_index', 'like', "%{$digits}%"));
        } else {
            $name = mb_strtolower(trim((string) ($data['name'] ?? '')));
            if ($name === '') {
                return null;
            }
            $q->whereHas('client', fn ($c) => $c->whereRaw('LOWER(TRIM(name)) = ?', [$name]));
        }

        return $q->latest('id')->first();
    }

        /**
     * Reuse the record behind this phone number if there is one.
     *
     * Two people can share an office line, but a candidate giving their own
     * mobile is almost always themselves — and splitting them across records
     * loses the interview history that this channel exists to keep.
     */
    private function findOrCreateCandidate(array $data): Client
    {
        if ($existing = Client::findByExactPhone($data['phone'] ?? null)) {
            return $existing;
        }

        return Client::create([
            'name'       => $data['name'],
            'phone'      => $data['phone'] ?? null,
            'intake_at'  => now(),
            'user_id'    => auth()->id(),
            'created_by' => auth()->id(),
        ]);
    }

    /** Roles already used, so the desk picks instead of retyping. */
    private function knownRoles()
    {
        return Visit::interviews()
            ->whereNotNull('interview_role')->where('interview_role', '!=', '')
            ->distinct()->orderBy('interview_role')->pluck('interview_role');
    }
}
