<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Visit;
use App\Exports\ClientsExport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ClientController extends Controller
{
    /**
     * Label for a guest who has nobody in particular to meet. Recording it
     * explicitly keeps the visit log readable and lets these be filtered out
     * of host-bound traffic later.
     */
    public const VISITOR = 'Visitor';

    /**
     * A guest with no host and no stated purpose is a plain visitor rather
     * than an incomplete record. Fill the purpose in so the log never shows
     * a blank row.
     */
    private function labelPlainVisitor(array $data): array
    {
        if (blank($data['visiting_person'] ?? null) && blank($data['meeting_purpose'] ?? null)) {
            $data['meeting_purpose'] = self::VISITOR;
        }

        return $data;
    }

    private function rules(): array
    {
        return [
            // Section 1
            'name'                => 'required|string|max:200',
            'contact'             => 'nullable|string|max:200',
            'phone'               => 'nullable|string|max:50',
            'industry'            => 'nullable|string|max:100',
            'designation'         => 'nullable|string|max:200',
            'address'             => 'nullable|string|max:300',
            'referral'            => 'nullable|string|max:200',
            'age'                 => 'nullable|integer|min:1|max:120',
            'gender'              => 'nullable|in:Male,Female,Other',
            // Section 2
            'goal'                => 'nullable|string',
            'challenges'          => 'nullable|string',
            'history'             => 'nullable|string',
            'intake_at'           => 'nullable|date',
            // Section 3
            'visiting_person'     => 'nullable|string|max:200',
            'host_id'             => 'nullable|exists:employees,id',
            'organization'        => 'nullable|string|max:200',
            'meeting_purpose'     => 'nullable|string|max:300',
            // Section 4
            'meeting_notes'       => 'nullable|string',
            'next_step'           => 'nullable|string',
            'followup_date'       => 'nullable|date',
            'next_meeting_agenda' => 'nullable|string',
            // Section 5
            'client_email'        => 'nullable|email|max:200',
            'client_mobile'       => 'nullable|string|max:50',
            'org_phone'           => 'nullable|string|max:50',
            'org_email'           => 'nullable|email|max:200',
            // Optional badge handed over at the desk.
            'id_card_id'          => 'nullable|exists:id_cards,id',
        ];
    }

    /**
     * Start and end of the current office week: Saturday–Friday.
     *
     * Carbon 3 removed the global setWeekStartsAt(), so the start day is
     * passed explicitly — the default is Monday, which used to hide
     * everything logged before it.
     */
    private function weekRange(): array
    {
        return [
            now()->startOfWeek(\Carbon\CarbonInterface::SATURDAY)->startOfDay(),
            now()->endOfWeek(\Carbon\CarbonInterface::FRIDAY)->endOfDay(),
        ];
    }

    public function index(Request $req)
    {
        $q = Client::query();

        // Filter on when the guest actually *visited*, not when they were first
        // registered. A regular's intake date is months old, so the old
        // intake_at filters hid every returning guest from Today and Week.
        $filter = $req->get('filter', 'all');
        if ($filter === 'today')     $q->visitedOn(today());
        elseif ($filter === 'week')  $q->visitedBetween(...$this->weekRange());
        elseif ($filter === 'month') $q->visitedInMonth(now()->month, now()->year);
        elseif ($filter === 'date' && $req->date) $q->visitedOn($req->date);

        // Follow-up status filter (independent of the intake filter above)
        $followup = $req->get('followup');
        if ($followup === 'overdue') {
            $q->whereNotNull('followup_date')
              ->whereNull('followup_completed_at')
              ->whereDate('followup_date', '<', today());
        } elseif ($followup === 'today') {
            $q->whereDate('followup_date', today())
              ->whereNull('followup_completed_at');
        } elseif ($followup === 'week') {
            $q->whereNotNull('followup_date')
              ->whereNull('followup_completed_at')
              ->whereBetween('followup_date', [today(), today()->addDays(7)]);
        } elseif ($followup === 'completed') {
            $q->whereNotNull('followup_completed_at');
        }

        if ($search = trim((string) $req->get('search'))) {
            $this->applySearch($q, $search);
            $this->applyRelevanceOrder($q, $search);
        }

        // Order by the most recent visit so returning guests surface, falling
        // back to intake for anyone with no visit rows.
        $clients = $q->with('createdBy')
            ->withCount('visits')
            ->withMax('visits', 'visit_date')
            ->orderByRaw('COALESCE(visits_max_visit_date, DATE(intake_at)) DESC')
            ->orderByDesc('intake_at')
            ->paginate(15)->withQueryString();

        return view('clients.index', compact('clients', 'filter', 'followup'));
    }

    /**
     * Free-text search across a client and its logged visits.
     *
     * Every whitespace-separated term must match somewhere (AND between terms,
     * OR across columns), so "Rahim Ahmed" finds a record whose name is "Rahim"
     * and whose organization is "Ahmed Traders" — the old single-blob LIKE
     * could never match a two-word query.
     *
     * Note: dates are only matched when the term actually looks like a date.
     * The previous version called Carbon::parse() on every search term, and
     * Carbon::parse('Rahim') returns *today* rather than throwing, which
     * silently mixed every one of today's guests into the results.
     */
    private function applySearch($q, string $search): void
    {
        $columns = [
            'name', 'contact', 'phone', 'designation', 'industry', 'address',
            'referral', 'organization', 'visiting_person', 'meeting_purpose',
            'client_email', 'client_mobile', 'org_phone', 'org_email',
            'goal', 'challenges', 'history', 'meeting_notes', 'next_step',
        ];

        foreach (preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $q->where(function ($q2) use ($term, $columns) {
                foreach ($columns as $col) {
                    $q2->orWhere($col, 'like', "%{$term}%");
                }

                // Phone: compare on digits only, so 01712-345678,
                // +8801712345678 and "01712 345678" all find each other.
                if ($phone = Client::normalizePhone($term)) {
                    $q2->orWhere('phone_index', 'like', "%{$phone}%");
                }

                // Dates: only when the term is genuinely date-shaped.
                // Includes visit dates, so searching a day finds everyone who
                // came that day — not only those registered that day.
                if ($date = $this->parseSearchDate($term)) {
                    $q2->orWhereDate('intake_at', $date)
                       ->orWhereDate('followup_date', $date)
                       ->orWhereHas('visits', fn ($v) => $v->whereDate('visit_date', $date));
                }

                // Also reach into the visit log, so searching a purpose or a
                // note from a past meeting surfaces the client.
                $q2->orWhereHas('visits', function ($v) use ($term) {
                    $v->where('host_name_raw', 'like', "%{$term}%")
                      ->orWhere('organization', 'like', "%{$term}%")
                      ->orWhere('purpose', 'like', "%{$term}%")
                      ->orWhere('meeting_notes', 'like', "%{$term}%")
                      ->orWhere('next_step', 'like', "%{$term}%");
                });
            });
        }
    }

    /**
     * Put the people whose *name* matches at the top.
     *
     * Results were ordered purely by intake date, so searching a guest's name
     * could bury them under someone who merely had that word in a meeting
     * note. Name matches now rank first — exact, then starts-with, then
     * contains — with the date ordering applied within each band.
     */
    private function applyRelevanceOrder($q, string $search): void
    {
        $q->orderByRaw(
            'CASE
                WHEN LOWER(name) = LOWER(?)    THEN 0
                WHEN LOWER(name) LIKE LOWER(?) THEN 1
                WHEN LOWER(name) LIKE LOWER(?) THEN 2
                ELSE 3
             END',
            [$search, $search . '%', '%' . $search . '%']
        );
    }

    /**
     * Parse a search term as a date, but only from an explicit list of formats.
     *
     * Bare Carbon::parse() is too eager here: it happily accepts "2026",
     * "August", "today" and even a phone number ("01712345678" becomes the
     * year 5678), each of which then ORs a spurious date match into the query.
     * It also reads "04/08/2026" as 4 August in American m/d/Y order, while
     * this app displays and enters dates as d/m/Y.
     */
    private function parseSearchDate(string $term): ?\Carbon\Carbon
    {
        $formats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'd/m/y', 'Y/m/d'];

        foreach ($formats as $format) {
            try {
                $date = \Carbon\Carbon::createFromFormat($format, $term);
                if ($date !== false) {
                    return $date->startOfDay();
                }
            } catch (\Throwable $e) {
                // wrong format for this term — try the next one
            }
        }

        return null;
    }

    public function dashboard()
    {
        // Guests on file. Someone whose only visits are interviews is a
        // candidate, not a guest — the Interviews channel counts them
        // instead. Every "guest" figure on this page uses the same scope,
        // or the numbers stop agreeing with each other: Female + Male used
        // to be able to add up to more than Total Guests, because the
        // breakdown tiles counted candidates that Total Guests did not.
        $guestScope = fn ($q) => $q->where(fn ($w) => $w
                        ->whereHas('visits', fn ($v) => $v->guestTraffic())
                        ->orWhereDoesntHave('visits'));

        $total      = Client::tap($guestScope)->count();
        // Arrivals, not registrations — a returning guest counts every time.
        // Candidates are included here: they did come through the door, and
        // this figure is about traffic at the desk, not who is "a guest".
        $today      = Visit::whereDate('visit_date', today())->count();
        $month      = Visit::whereMonth('visit_date', now()->month)->whereYear('visit_date', now()->year)->count();
        $inBuilding = Visit::inBuilding()->count();
        $genders    = Client::tap($guestScope)
                        ->selectRaw('gender, count(*) as cnt')->groupBy('gender')->pluck('cnt', 'gender');
        $avgAge     = Client::tap($guestScope)->whereNotNull('age')->avg('age');
        $recent     = Client::tap($guestScope)->with('createdBy')
                        ->withMax('visits', 'visit_date')
                        ->orderByRaw('COALESCE(visits_max_visit_date, DATE(intake_at)) DESC')
                        ->take(5)->get();
        $industries = Client::tap($guestScope)
                        ->selectRaw('industry, count(*) as cnt')->whereNotNull('industry')
                        ->groupBy('industry')->orderByDesc('cnt')->take(6)->get();

        // Follow-ups due in next 7 days (excludes ones already marked complete)
        $followups = Client::whereNotNull('followup_date')
                        ->whereNull('followup_completed_at')
                        ->whereBetween('followup_date', [today(), today()->addDays(7)])
                        ->orderBy('followup_date')->take(5)->get();

        $followupsOverdueCount = Client::whereNotNull('followup_date')
                        ->whereNull('followup_completed_at')
                        ->whereDate('followup_date', '<', today())
                        ->count();

        $followupsWeekCount = Client::whereNotNull('followup_date')
                        ->whereNull('followup_completed_at')
                        ->whereBetween('followup_date', [today(), today()->addDays(7)])
                        ->count();

        return view('dashboard', compact(
            'total','today','month','inBuilding','genders','avgAge','recent','industries',
            'followups','followupsOverdueCount','followupsWeekCount'
        ));
    }

    public function create()
    {
        return view('clients.create', ['availableCards' => $this->availableCards()]);
    }

    /**
     * Find an existing guest by phone number.
     *
     * The front desk types a number and we say "this is Rahim, he's been here
     * 6 times" before a second record for the same person gets created.
     * Matching is on the normalised digits, so any format finds them.
     */
    public function lookup(Request $req)
    {
        $phone = Client::normalizePhone((string) $req->get('phone'));

        if (! $phone) {
            return response()->json([]);
        }

        $matches = Client::where('phone_index', 'like', "%{$phone}%")
            ->withCount('visits')
            ->withMax('visits', 'visit_date')
            ->orderByDesc('visits_count')
            ->limit(5)
            ->get();

        return response()->json($matches->map(fn ($c) => [
            'id'          => $c->id,
            'name'        => $c->name,
            'phone'       => $c->phone,
            'organization' => $c->organization,
            'designation' => $c->designation,
            'visits'      => $c->visits_count,
            // Automatic watchlist screening — the desk is told without
            // having to remember to check a separate list.
            'flagged'     => $c->isFlagged(),
            'flag_status' => $c->blacklist_status,
            'flag_reason' => $c->blacklist_reason,
            'last_visit'  => $c->visits_max_visit_date
                ? \Carbon\Carbon::parse($c->visits_max_visit_date)->format('d M Y')
                : null,
            'url'         => route('clients.show', $c),
            'arrive_url'  => route('visits.store', $c),
        ]));
    }

    /** Badges the front desk can hand out right now. */
    private function availableCards()
    {
        return \App\Models\IdCard::available()
            ->orderByRaw('category, LENGTH(card_number), card_number')
            ->get(['id', 'card_number', 'category']);
    }

    /**
     * Give the guest a badge as part of saving the form, so the front desk
     * does it in one go instead of a second trip to the Attendance board.
     * A clash (card taken in the meantime) is a quiet no-op — it must never
     * stop the guest being logged.
     */
    private function issueCardIfChosen(?int $cardId, Visit $visit): void
    {
        if (! $cardId) {
            return;
        }

        \App\Models\IdCard::find($cardId)?->issueTo($visit);
    }

    public function store(Request $req)
    {
        $data = $req->validate($this->rules());

        // Not a client column — pulled out before the record is written.
        $cardId = $data['id_card_id'] ?? null;
        unset($data['id_card_id']);

        $data['user_id']    = auth()->id();
        $data['created_by'] = auth()->id();

        // Check-in is stamped here, at the moment of saving — not from a value
        // rendered into the form when the page was opened. The front desk often
        // leaves New Entry open between guests, so a page-load timestamp could
        // be minutes or hours stale. The form only sends intake_at when someone
        // deliberately overrides it for a late-logged arrival.
        $data['intake_at'] = $data['intake_at'] ?? now();
        $data = $this->labelPlainVisitor($data);

        $client = Client::create($data);

        // The intake *is* an arrival, so it gets a visit row like any other.
        // Migrated history works the same way, which keeps visit counts honest.
        $visit = $this->recordIntakeVisit($client);
        $this->issueCardIfChosen($cardId, $visit);

        return redirect()->route('clients.index')->with('success', $data['name'] . ' added successfully.');
    }

    /**
     * Create the visit row representing the guest's first arrival.
     */
    private function recordIntakeVisit(Client $client): Visit
    {
        return $client->visits()->create([
            'host_id'             => $client->host_id,
            'host_name_raw'       => $client->visiting_person,
            'status'              => Visit::CHECKED_IN,
            'purpose'             => $client->meeting_purpose,
            'is_walk_in'          => blank($client->visiting_person),
            'visit_date'          => $client->intake_at->toDateString(),
            'check_in_at'         => $client->intake_at,
            'checked_in_by'       => auth()->id(),
            'organization'        => $client->organization,
            'meeting_notes'       => $client->meeting_notes,
            'next_step'           => $client->next_step,
            'followup_date'       => $client->followup_date,
            'next_meeting_agenda' => $client->next_meeting_agenda,
            'created_by'          => auth()->id(),
        ]);
    }

    public function show(Client $client)
    {
        $client->load('createdBy', 'updatedBy', 'visits.createdBy', 'visits.currentCardIssue.idCard');

        return view('clients.show', [
            'client'         => $client,
            'availableCards' => $this->availableCards(),
            // Roles already used, so the desk picks rather than retypes.
            'interviewRoles' => Visit::interviews()
                ->whereNotNull('interview_role')->where('interview_role', '!=', '')
                ->distinct()->orderBy('interview_role')->pluck('interview_role'),
        ]);
    }

    /**
     * Log a new visit/meeting entry for this client.
     * Also syncs the client's "current" meeting fields so existing
     * reminders/filters (which read directly off the clients table)
     * keep working without changes.
     */
    public function storeVisit(Request $req, Client $client)
    {
        $data = $req->validate([
            // Nullable, not required — the form only sends a date when the
            // front desk is deliberately back-dating a visit.
            'visit_date'           => 'nullable|date',
            'visiting_person'      => 'nullable|string|max:200',
            'organization'         => 'nullable|string|max:200',
            'meeting_purpose'      => 'nullable|string|max:300',
            'meeting_notes'        => 'nullable|string',
            'next_step'            => 'nullable|string',
            'followup_date'        => 'nullable|date',
            'next_meeting_agenda'  => 'nullable|string',
            'id_card_id'           => 'nullable|exists:id_cards,id',
            // The interview channel: same desk, same badge, tagged so
            // recruitment traffic can be reported on separately.
            'visit_type'           => 'nullable|in:' . implode(',', array_keys(Visit::TYPES)),
            // Required once the box is ticked — an interview with no role is
            // invisible in the per-role breakdown the channel exists for.
            'interview_role'       => 'required_if:visit_type,' . Visit::TYPE_INTERVIEW . '|nullable|string|max:200',
        ]);

        $data['created_by'] = auth()->id();
        $data = $this->labelPlainVisitor($data);

        $isInterview = ($data['visit_type'] ?? Visit::TYPE_GUEST) === Visit::TYPE_INTERVIEW;

        // Normalise to a plain Y-m-d string before comparing. today() returns a
        // Carbon instance, and comparing that against a date string is always
        // unequal — which silently marked every visit as back-dated.
        $visitDate = isset($data['visit_date'])
            ? \Carbon\Carbon::parse($data['visit_date'])->toDateString()
            : today()->toDateString();

        $backdated = $visitDate !== today()->toDateString();

        // Written to `visits`, so a visit logged here also shows up on the
        // Attendance board. Field names differ from the old client_visits
        // shape: visiting_person → host_name_raw, meeting_purpose → purpose.
        $visit = $client->visits()->create([
            'host_id'             => $client->host_id,
            'host_name_raw'       => $data['visiting_person'] ?? $client->visiting_person,
            'purpose'             => $data['meeting_purpose'] ?? null,
            'organization'        => $data['organization'] ?? null,
            'is_walk_in'          => blank($data['visiting_person'] ?? $client->visiting_person),
            'visit_date'          => $visitDate,
            // A visit logged for today means they are here now. A back-dated
            // one is a historic note, so it is not put in the building.
            'status'              => $backdated ? Visit::COMPLETED : Visit::CHECKED_IN,
            'check_in_at'         => $backdated ? null : now(),
            'checked_in_by'       => $backdated ? null : auth()->id(),
            'meeting_notes'       => $data['meeting_notes'] ?? null,
            'next_step'           => $data['next_step'] ?? null,
            'followup_date'       => $data['followup_date'] ?? null,
            'next_meeting_agenda' => $data['next_meeting_agenda'] ?? null,
            'created_by'          => auth()->id(),
            'visit_type'          => $isInterview ? Visit::TYPE_INTERVIEW : Visit::TYPE_GUEST,
            'interview_role'      => $isInterview ? ($data['interview_role'] ?? null) : null,
        ]);

        // A badge only makes sense for someone actually here now.
        if (! $backdated) {
            $this->issueCardIfChosen($data['id_card_id'] ?? null, $visit);
        }

        // Only the genuinely client-level state is carried up to the parent row.
        //
        // Per-visit detail — purpose, notes, next step, agenda — deliberately
        // is NOT copied any more. It used to be, which meant logging a second
        // visit overwrote the guest's original intake notes with the new ones
        // and the first visit's detail was lost from the record. That data
        // now lives on its own `visits` row and is read from there.
        $update = [
            'visiting_person' => $data['visiting_person'] ?? $client->visiting_person,
            'organization'    => $data['organization']    ?? $client->organization,
            'updated_by'      => auth()->id(),
        ];

        // Follow-up state is only disturbed when this visit actually sets a new
        // follow-up date. It used to be reset on *every* visit, which re-opened
        // follow-ups already marked done and re-armed reminders that had
        // already been sent — so an unrelated drop-in triggered the whole
        // reminder cycle again.
        if (! empty($data['followup_date'])) {
            $update['followup_date']            = $data['followup_date'];
            $update['followup_completed_at']    = null;
            $update['reminder_day_before_sent'] = false;
            $update['reminder_due_today_sent']  = false;
        }

        $client->update($update);

        return redirect()->route('clients.show', $client)->with('success', $isInterview
            ? 'Interview logged.' . ($visit->interview_role ? " Role: {$visit->interview_role}." : '')
            : 'New visit logged.');
    }

    /**
     * Delete a mistaken visit log entry.
     *
     * Admins can delete any visit. Staff can only undo one dated *today* —
     * added 2026-08-09 so an accidental "Arriving now" tap (e.g. the wrong
     * person on the Regulars one-tap list) can be corrected by whoever made
     * it, without waiting on an admin. A visit from a previous day stays
     * admin-only: this is a same-day undo, not a general way to edit history.
     *
     * There is no Recycle Bin for visits (see the "visits has no deleted_at"
     * note elsewhere) — this stays a genuine, irrecoverable delete either way.
     */
    public function destroyVisit(Client $client, Visit $visit)
    {
        if ($visit->client_id !== $client->id) abort(404);

        if (! auth()->user()->isAdmin() && ! $visit->visit_date->isToday()) {
            abort(403, "Only an admin can delete a visit logged on a previous day.");
        }

        $visit->delete();
        return back()->with('info', 'Visit entry deleted.');
    }

    public function edit(Client $client)   { return view('clients.edit', compact('client')); }

    public function update(Request $req, Client $client)
    {
        $data = $req->validate($this->rules());
        unset($data['id_card_id']); // not a client column

        $originalIntake = $client->intake_at;

        $data['updated_by'] = auth()->id();
        $client->update($data);

        $this->syncIntakeVisit($client, $originalIntake);

        return redirect()->route('clients.show', $client)->with('success', 'Record updated.');
    }

    /**
     * Keep the guest's first visit in step with a corrected check-in time.
     *
     * Filters read `visits.visit_date`, so editing `intake_at` without moving
     * the intake visit would leave the guest dated one way in their record and
     * another in the Today list — correcting a time made them vanish from it.
     */
    private function syncIntakeVisit(Client $client, $originalIntake): void
    {
        if (! $client->intake_at || ($originalIntake && $client->intake_at->equalTo($originalIntake))) {
            return;
        }

        $intakeVisit = $client->visits()->orderBy('visit_date')->orderBy('id')->first();

        if (! $intakeVisit) {
            return;
        }

        $intakeVisit->update([
            'visit_date'  => $client->intake_at->toDateString(),
            'check_in_at' => $intakeVisit->check_in_at ? $client->intake_at : null,
        ]);
    }

    /**
     * Manually mark a client's current follow-up as done.
     * Does not touch followup_date itself — just records that it was handled.
     */
    public function completeFollowup(Client $client)
    {
        if (! $client->followup_date) {
            return back()->with('error', 'This record has no follow-up date set.');
        }

        $client->update(['followup_completed_at' => now()]);

        return back()->with('success', "Follow-up for {$client->name} marked as done.");
    }

    /**
     * Undo a manual follow-up completion (in case it was clicked by mistake).
     */
    public function reopenFollowup(Client $client)
    {
        $client->update(['followup_completed_at' => null]);

        return back()->with('info', "Follow-up for {$client->name} reopened.");
    }

    /**
     * Change a follow-up to a new date (postpone/reschedule).
     * Resets reminder flags so the new date gets its own reminders.
     */
    public function postponeFollowup(Request $req, Client $client)
    {
        $data = $req->validate([
            'new_followup_date' => 'required|date',
        ]);

        $client->update([
            'followup_date'             => $data['new_followup_date'],
            'followup_completed_at'     => null,
            'reminder_day_before_sent'  => false,
            'reminder_due_today_sent'   => false,
        ]);

        return back()->with('success', "Follow-up for {$client->name} moved to " . \Carbon\Carbon::parse($data['new_followup_date'])->format('d M Y') . '.');
    }

    /**
     * Cancel a follow-up entirely — clears the date so it stops showing
     * as due/overdue and stops triggering reminders.
     */
    public function cancelFollowup(Client $client)
    {
        $client->update([
            'followup_date'             => null,
            'followup_completed_at'     => null,
            'reminder_day_before_sent'  => false,
            'reminder_due_today_sent'   => false,
        ]);

        return back()->with('info', "Follow-up for {$client->name} cancelled.");
    }

    public function destroy(Client $client)
    {
        if (! auth()->user()->isAdmin()) abort(403);
        $name = $client->name;
        $client->delete(); // soft delete — recoverable from the Recycle Bin
        return redirect()->route('clients.index')->with('info', "$name moved to Recycle Bin.");
    }

    /**
     * Recycle Bin — list soft-deleted clients (admin only).
     */
    public function trash(Request $req)
    {
        if (! auth()->user()->isAdmin()) abort(403);

        $q = Client::onlyTrashed();

        if ($search = $req->get('search')) {
            $q->where('name', 'like', "%$search%");
        }

        $clients = $q->orderByDesc('deleted_at')->paginate(15)->withQueryString();

        return view('clients.trash', compact('clients'));
    }

    /**
     * Restore a soft-deleted client (admin only).
     */
    public function restore(int $id)
    {
        if (! auth()->user()->isAdmin()) abort(403);

        $client = Client::onlyTrashed()->findOrFail($id);
        $client->restore();

        return redirect()->route('clients.trash')->with('success', "{$client->name} restored.");
    }

    /**
     * Permanently delete a client — no recovery after this (admin only).
     */
    public function forceDelete(int $id)
    {
        if (! auth()->user()->isAdmin()) abort(403);

        $client = Client::onlyTrashed()->findOrFail($id);
        $name = $client->name;
        $client->forceDelete();

        return redirect()->route('clients.trash')->with('info', "$name permanently deleted.");
    }

    public function export(string $filter = 'all')
    {
        if (! auth()->user()->isAdmin()) abort(403);
        $filename = 'Guest_Records_' . now()->format('Y-m-d') . '.xlsx';
        return Excel::download(new ClientsExport($filter), $filename);
    }
}
