<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        // Section 1
        'name','contact','phone','industry','designation','address',
        'referral','age','gender',
        // Section 2
        'goal','challenges','history',
        // Section 3
        'visiting_person','host_id','organization','meeting_purpose',
        // Section 4
        'meeting_notes','next_step','followup_date','next_meeting_agenda','followup_completed_at',
        // Must be fillable: SendFollowupReminders marks them with update(),
        // and mass assignment silently drops anything not listed here — so
        // the "already sent" flag never stuck and reminders repeated on every
        // run of the command.
        'reminder_day_before_sent','reminder_due_today_sent',
        // Watchlist. Same trap as the reminder flags above: anything set with
        // update() has to be listed here or mass assignment drops it silently.
        'blacklist_status','blacklist_reason','blacklisted_by','blacklisted_at',
        'blacklist_confirmed_by','blacklist_confirmed_at',
        'is_regular','regular_tagged_by','regular_tagged_at',
        // Section 5
        'client_email','client_mobile','org_phone','org_email',
        // Meta
        'intake_at','user_id','created_by','updated_by',
    ];

    protected $casts = [
        'intake_at'              => 'datetime',
        'followup_date'          => 'date',
        'followup_completed_at'  => 'datetime',
        'blacklisted_at'         => 'datetime',
        'blacklist_confirmed_at' => 'datetime',
        'merged_at'              => 'datetime',
        'regular_tagged_at'      => 'datetime',
        'is_regular'             => 'boolean',
    ];

    /**
     * Keep the searchable phone index in step with whatever numbers are
     * currently on the record.
     */
    protected static function booted(): void
    {
        static::saving(function (Client $client) {
            $client->phone_index = static::buildPhoneIndex($client);
        });
    }

    /**
     * Every phone number on the record, normalized and space-joined, so a
     * single LIKE can match any of them.
     */
    public static function buildPhoneIndex(Client $client): ?string
    {
        $numbers = collect([$client->phone, $client->client_mobile, $client->org_phone])
            ->map(fn ($n) => static::normalizePhone((string) $n))
            ->filter()
            ->unique();

        return $numbers->isEmpty() ? null : $numbers->implode(' ');
    }

    /**
     * Reduce a phone number to comparable digits.
     *
     * Bangladeshi numbers arrive as 01712345678, +8801712345678, 8801712345678
     * or with dashes and spaces. Taking the last 10 digits collapses all of
     * those to the same 1712345678. Shorter strings (landlines, partial
     * searches) are kept as-is so they still match as a substring.
     */
    public static function normalizePhone(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);

        if (strlen($digits) >= 10) {
            return substr($digits, -10);
        }

        return strlen($digits) >= 4 ? $digits : null;
    }

    /**
     * The single record this phone number belongs to, or null.
     *
     * Deliberately strict, because the caller uses it to file a visit against
     * an existing person without asking anyone. `phone_index` is a
     * space-joined list of normalised numbers, and a naive LIKE '%digits%'
     * matches any substring — so a four-digit extension like "1234" matched
     * 01712345678 and silently filed the visit under a stranger.
     *
     * So: only a full 10-digit number is trusted, it must equal one of the
     * tokens outright rather than appear inside one, and an ambiguous result
     * (two people, e.g. a shared office line) returns null so the caller
     * creates a fresh record instead of guessing.
     */
    public static function findByExactPhone(?string $raw): ?self
    {
        $digits = static::normalizePhone($raw);

        // Anything shorter than a full number is an extension or a fragment.
        if (! $digits || strlen($digits) < 10) {
            return null;
        }

        $matches = static::where('phone_index', 'like', "%{$digits}%")
            ->orderBy('id')
            ->get()
            ->filter(fn (self $c) => in_array($digits, preg_split('/\s+/', (string) $c->phone_index) ?: [], true));

        // Two people can share an office line — do not pick one of them.
        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * Fields carried over from a duplicate when the keeper has none.
     * Deliberately excludes anything that would rewrite the keeper's own
     * history — notes, purpose and follow-up state stay as they are.
     */
    private const MERGEABLE_FIELDS = [
        'contact', 'phone', 'industry', 'designation', 'address', 'referral',
        'age', 'gender', 'goal', 'challenges', 'history',
        'visiting_person', 'host_id', 'organization',
        'client_email', 'client_mobile', 'org_phone', 'org_email',
    ];

    // ── Regulars ────────────────────────────────────────────────────────

    public function regularTaggedBy() { return $this->belongsTo(User::class, 'regular_tagged_by'); }

    /** How many visits count as a regular, and over what window. */
    public static function regularThreshold(): array
    {
        return [
            (int) config('guestcrm.regular.visits', 5),
            (int) config('guestcrm.regular.within_days', 30),
        ];
    }

    /**
     * Visits inside the configured recency window.
     *
     * Reads a `recent_visits_count` alias when the query has already loaded
     * it, so a list of regulars doesn't fire one query per row.
     */
    public function recentVisitCount(): int
    {
        if (! is_null($this->recent_visits_count)) {
            return (int) $this->recent_visits_count;
        }

        [, $days] = static::regularThreshold();

        return $this->visits()->guestTraffic()
            ->whereDate('visit_date', '>=', today()->subDays($days))->count();
    }

    /** Meets the automatic rule on visit frequency alone. */
    public function isAutoRegular(): bool
    {
        [$visits] = static::regularThreshold();

        return $this->recentVisitCount() >= $visits;
    }

    /** A regular either because staff said so, or because they keep coming. */
    public function isRegular(): bool
    {
        return (bool) $this->is_regular || $this->isAutoRegular();
    }

    /** Add the recency count used by the regular rule. */
    public function scopeWithRecentVisits($q)
    {
        [, $days] = static::regularThreshold();

        return $q->withCount(['visits as recent_visits_count' => fn ($v) =>
            $v->guestTraffic()->whereDate('visit_date', '>=', today()->subDays($days))
        ]);
    }

    /** Tagged by hand, or meeting the automatic rule. */
    public function scopeRegulars($q)
    {
        [$visits, $days] = static::regularThreshold();

        return $q->withRecentVisits()->where(fn ($w) => $w
            ->where('is_regular', true)
            // guestTraffic(): three interview rounds is not a returning client.
            ->orWhereHas('visits', fn ($v) =>
                $v->guestTraffic()->whereDate('visit_date', '>=', today()->subDays($days)),
                '>=', $visits
            ));
    }

    /** Flagged by a staff member, not yet confirmed by an admin. */
    public const FLAG_PENDING = 'pending';
    /** Confirmed by an admin. */
    public const FLAG_CONFIRMED = 'confirmed';

    public function blacklistedBy()          { return $this->belongsTo(User::class, 'blacklisted_by'); }
    public function blacklistConfirmedBy()   { return $this->belongsTo(User::class, 'blacklist_confirmed_by'); }

    /** On the watchlist at all — pending or confirmed. */
    public function isFlagged(): bool
    {
        return in_array($this->blacklist_status, [self::FLAG_PENDING, self::FLAG_CONFIRMED], true);
    }

    public function isFlagConfirmed(): bool
    {
        return $this->blacklist_status === self::FLAG_CONFIRMED;
    }

    public function scopeFlagged($q)
    {
        return $q->whereIn('blacklist_status', [self::FLAG_PENDING, self::FLAG_CONFIRMED]);
    }

    /** The record this one was folded into, if it was a duplicate. */
    public function mergedInto()
    {
        return $this->belongsTo(Client::class, 'merged_into_id');
    }

    /** Duplicates that were folded into this record. */
    public function mergedFrom()
    {
        return $this->hasMany(Client::class, 'merged_into_id');
    }

    public function wasMerged(): bool
    {
        return ! is_null($this->merged_into_id);
    }

    /**
     * Fold a duplicate record into this one.
     *
     * Every visit moves across, blank fields are filled in from the duplicate,
     * and the duplicate is soft-deleted with a pointer back here. Nothing is
     * destroyed: the row survives, its history is now attached to the keeper,
     * and `merged_into_id` records where it went.
     *
     * Returns the number of visits moved.
     */
    public function absorb(Client $duplicate, ?int $userId = null): int
    {
        if ($duplicate->is($this)) {
            return 0;
        }

        $moved = $duplicate->visits()->count();
        $duplicate->visits()->update(['client_id' => $this->id]);

        // Fill gaps only — never overwrite something already recorded here.
        $fill = [];
        foreach (self::MERGEABLE_FIELDS as $field) {
            if (blank($this->{$field}) && filled($duplicate->{$field})) {
                $fill[$field] = $duplicate->{$field};
            }
        }

        // Keep the earliest arrival as the intake date.
        if ($duplicate->intake_at && $this->intake_at && $duplicate->intake_at->lt($this->intake_at)) {
            $fill['intake_at'] = $duplicate->intake_at;
        }

        if ($fill) {
            $this->update($fill);
        }

        $duplicate->forceFill([
            'merged_into_id' => $this->id,
            'merged_at'      => now(),
            'merged_by'      => $userId ?? auth()->id(),
        ])->save();

        $duplicate->delete(); // soft delete — recoverable from the Recycle Bin

        return $moved;
    }

    /**
     * Groups of live records sharing a phone number.
     *
     * @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, Client>>
     */
    public static function duplicateGroups()
    {
        return static::whereNotNull('phone_index')
            ->where('phone_index', '!=', '')
            ->withCount('visits')
            ->withMax('visits', 'visit_date')
            ->orderBy('id')
            ->get()
            ->groupBy('phone_index')
            ->filter(fn ($group) => $group->count() > 1);
    }

    /**
     * How many phone numbers are shared by more than one live record.
     *
     * A count only — the sidebar badge needs the number on every page render,
     * and duplicateGroups() loads every client to build its collections.
     */
    public static function duplicateGroupCount(): int
    {
        return static::query()
            ->whereNotNull('phone_index')
            ->where('phone_index', '!=', '')
            ->groupBy('phone_index')
            ->havingRaw('COUNT(*) > 1')
            ->get(['phone_index'])
            ->count();
    }

    /**
     * The guest's first recorded arrival.
     *
     * The meeting fields still on this table (`meeting_purpose`,
     * `meeting_notes`, `next_step`, `next_meeting_agenda`) are the *intake
     * snapshot* — what was recorded at first contact. They are written once
     * and never overwritten; every subsequent visit's detail lives on its own
     * `visits` row. The columns are kept rather than dropped so no historic
     * data is lost.
     */
    public function intakeVisit()
    {
        return $this->hasOne(Visit::class)->orderBy('visit_date')->orderBy('id');
    }

    /** The staff member this guest came to see, when they're on the staff list. */
    public function host()      { return $this->belongsTo(Employee::class, 'host_id'); }

    public function user()      { return $this->belongsTo(User::class); }
    public function createdBy() { return $this->belongsTo(User::class, 'created_by'); }
    public function updatedBy() { return $this->belongsTo(User::class, 'updated_by'); }
    /**
     * Every arrival on record, including the original intake.
     *
     * Points at the `visits` table. The older `client_visits` table is kept
     * intact as an archive — its rows were copied here, not moved — and is
     * still readable through legacyVisits() below.
     */
    public function visits()    { return $this->hasMany(Visit::class)->orderByDesc('visit_date')->orderByDesc('id'); }

    /**
     * The original pre-cutover visit log. Read-only in practice; nothing
     * writes here any more. Retained deliberately so the source data behind
     * the migration is never lost.
     */
    public function legacyVisits() { return $this->hasMany(ClientVisit::class)->orderByDesc('visit_date')->orderByDesc('id'); }

    /**
     * Guests who actually came in on a given day.
     *
     * "Today's guests" means people who *visited* today — not people who were
     * first registered today. A regular who has been coming for months has an
     * intake date from months ago, so filtering on `intake_at` hid every
     * returning guest from the Today list.
     */
    public function scopeVisitedOn($q, $date)
    {
        return $q->whereHas('visits', fn ($v) => $v->whereDate('visit_date', $date));
    }

    /**
     * Guests with at least one visit inside the given date range, inclusive.
     *
     * Uses whereDate rather than whereBetween: the date cast stores
     * "2026-08-14 00:00:00", which string-compares as greater than a bare
     * "2026-08-14" and silently dropped the final day of every range.
     */
    public function scopeVisitedBetween($q, $from, $to)
    {
        $from = \Carbon\Carbon::parse($from)->toDateString();
        $to   = \Carbon\Carbon::parse($to)->toDateString();

        return $q->whereHas('visits', fn ($v) => $v
            ->whereDate('visit_date', '>=', $from)
            ->whereDate('visit_date', '<=', $to));
    }

    /** Guests with a visit in the given calendar month. */
    public function scopeVisitedInMonth($q, int $month, int $year)
    {
        return $q->whereHas('visits', fn ($v) => $v->whereMonth('visit_date', $month)->whereYear('visit_date', $year));
    }

    /**
     * True if a follow-up is set and has been manually marked done.
     */
    public function isFollowupCompleted(): bool
    {
        return !is_null($this->followup_completed_at);
    }

    /**
     * True if a follow-up exists, isn't completed, and its date has passed.
     */
    public function isFollowupOverdue(): bool
    {
        return $this->followup_date
            && !$this->isFollowupCompleted()
            && $this->followup_date->isPast();
    }

    /**
     * True if a follow-up exists, isn't completed, and is due within 3 days.
     */
    public function isFollowupSoon(): bool
    {
        // Carbon 3's diff methods are signed: a follow-up 100 days out gave
        // diffInDays() == -100, which is <= 3, so every future follow-up came
        // back as "Soon" and the amber badge meant nothing. Compared directly
        // against the cut-off instead, which has no sign to get wrong.
        return $this->followup_date
            && !$this->isFollowupCompleted()
            && !$this->isFollowupOverdue()
            && $this->followup_date->lte(today()->addDays(3));
    }
}
