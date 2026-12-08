<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One guest arrival: who came, who they came to see, whether it was approved,
 * and when they entered and left.
 */
class Visit extends Model
{
    use HasFactory;

    /** Awaiting the host's decision. */
    public const PENDING = 'pending';
    /** Host accepted; guest has not arrived at the desk yet. */
    public const APPROVED = 'approved';
    /** Host declined. Kept for the audit trail. */
    public const REJECTED = 'rejected';
    /** Approved but never turned up. */
    public const NO_SHOW = 'no_show';
    /** In the building now. */
    public const CHECKED_IN = 'checked_in';
    /** Left the building. */
    public const CHECKED_OUT = 'checked_out';
    /** Historic record migrated from the old tables; no timing data. */
    public const COMPLETED = 'completed';

    /** Ordinary guest traffic. */
    public const TYPE_GUEST = 'guest';
    /** Someone here to be interviewed for a role. */
    public const TYPE_INTERVIEW = 'interview';

    public const TYPES = [
        self::TYPE_GUEST     => 'Guest',
        self::TYPE_INTERVIEW => 'Interview',
    ];

    public const STATUSES = [
        self::PENDING, self::APPROVED, self::REJECTED, self::NO_SHOW,
        self::CHECKED_IN, self::CHECKED_OUT, self::COMPLETED,
    ];

    protected $fillable = [
        'client_id', 'host_id', 'host_name_raw', 'status', 'purpose',
        'is_walk_in', 'accompanying_count', 'visit_date',
        'requested_by', 'decided_by', 'decided_at', 'decision_reason',
        'check_in_at', 'check_out_at', 'checked_in_by', 'checked_out_by',
        'override_reason', 'overridden_by',
        'meeting_notes', 'next_step', 'followup_date', 'next_meeting_agenda',
        'organization', 'created_by',
        'visit_type', 'interview_role',
    ];

    /**
     * Mirror the column default in PHP — a freshly built visit must know it is
     * guest traffic before it has been re-read from the database.
     */
    protected $attributes = [
        'visit_type' => self::TYPE_GUEST,
    ];

    protected $casts = [
        'visit_date'    => 'date',
        'followup_date' => 'date',
        'decided_at'    => 'datetime',
        'check_in_at'   => 'datetime',
        'check_out_at'  => 'datetime',
        'is_walk_in'    => 'boolean',
    ];

    // ── Relations ───────────────────────────────────────────────────────

    // withTrashed(): a visit is a historical fact — it must keep displaying
    // the guest's name even after their client record is later archived
    // (admin soft-delete from Manage Clients). Without this, every view that
    // reads $visit->client (Attendance, Interview channel, Stakeholder
    // queue) got a silent null the moment that happened, and Blade's crash
    // on the resulting route(clients.show, null) took out the whole page,
    // not just that one row. See QaRegressionTest::
    // test_attendance_survives_a_visits_client_being_soft_deleted.
    public function client(): BelongsTo       { return $this->belongsTo(Client::class)->withTrashed(); }
    public function host(): BelongsTo         { return $this->belongsTo(Employee::class, 'host_id'); }
    public function requestedBy(): BelongsTo  { return $this->belongsTo(User::class, 'requested_by'); }
    public function decidedBy(): BelongsTo    { return $this->belongsTo(User::class, 'decided_by'); }
    public function checkedInBy(): BelongsTo  { return $this->belongsTo(User::class, 'checked_in_by'); }
    public function checkedOutBy(): BelongsTo { return $this->belongsTo(User::class, 'checked_out_by'); }
    public function createdBy(): BelongsTo    { return $this->belongsTo(User::class, 'created_by'); }

    public function cardIssues()
    {
        return $this->hasMany(IdCardIssue::class)->orderByDesc('issued_at');
    }

    /** The badge this guest is holding right now, if any. */
    public function currentCardIssue()
    {
        return $this->hasOne(IdCardIssue::class)->whereNull('returned_at')->latestOfMany('issued_at');
    }

    // ── Scopes ──────────────────────────────────────────────────────────

    /** Waiting on a host decision. */
    public function scopePending(Builder $q): Builder
    {
        return $q->where('status', self::PENDING);
    }

    /** Physically in the building right now. */
    public function scopeInBuilding(Builder $q): Builder
    {
        return $q->where('status', self::CHECKED_IN);
    }

    public function scopeForDate(Builder $q, $date): Builder
    {
        return $q->whereDate('visit_date', $date);
    }

    /** The queue a given stakeholder needs to action. */
    public function scopeForHost(Builder $q, int $employeeId): Builder
    {
        return $q->where('host_id', $employeeId);
    }

    // ── State ───────────────────────────────────────────────────────────

    public function isPending(): bool    { return $this->status === self::PENDING; }
    public function isInBuilding(): bool { return $this->status === self::CHECKED_IN; }
    public function isDecided(): bool    { return ! is_null($this->decided_at); }

    /** Front desk admitted this guest before the host answered. */
    public function wasOverridden(): bool
    {
        return ! is_null($this->override_reason);
    }

    /**
     * A plain visitor with nobody to meet skips approval entirely — there is
     * no host to ask.
     */
    public function needsApproval(): bool
    {
        return ! $this->is_walk_in && ! is_null($this->host_id);
    }

    /** How long they have been in, or were in. Null until check-in. */
    public function dwellMinutes(): ?int
    {
        if (! $this->check_in_at) {
            return null;
        }

        // Cast: Carbon 3 returns a float, and the ?int return type would
        // otherwise coerce it lossily.
        return (int) $this->check_in_at->diffInMinutes($this->check_out_at ?? now());
    }

    public function dwellForHumans(): ?string
    {
        $mins = $this->dwellMinutes();

        if (is_null($mins)) {
            return null;
        }

        $h = intdiv($mins, 60);
        $m = $mins % 60;

        return $h ? "{$h}h {$m}m" : "{$m}m";
    }

    /** Display name for the host, falling back to whatever was typed. */
    public function hostLabel(): string
    {
        if ($this->host) {
            return $this->host->full_label;
        }

        return $this->host_name_raw ?: '—';
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::PENDING     => 'Awaiting approval',
            self::APPROVED    => 'Approved',
            self::REJECTED    => 'Rejected',
            self::NO_SHOW     => 'No show',
            self::CHECKED_IN  => 'In building',
            self::CHECKED_OUT => 'Checked out',
            self::COMPLETED   => 'Completed',
            default           => ucfirst($this->status),
        };
    }

    // ── The interview channel ───────────────────────────────────────────

    public function isInterview(): bool
    {
        return $this->visit_type === self::TYPE_INTERVIEW;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->visit_type] ?? 'Guest';
    }

    /** Only candidates. */
    public function scopeInterviews(Builder $q): Builder
    {
        return $q->where('visit_type', self::TYPE_INTERVIEW);
    }

    /**
     * Everything that is not recruitment traffic.
     *
     * Guest counts and the regulars rule use this: a candidate attending three
     * interview rounds is not a returning client, and used to be auto-promoted
     * to "Regular" with a one-tap arrival button.
     */
    public function scopeGuestTraffic(Builder $q): Builder
    {
        return $q->where('visit_type', '!=', self::TYPE_INTERVIEW);
    }
}
