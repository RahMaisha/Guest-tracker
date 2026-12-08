<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A physical visitor badge.
 *
 * Whether a card is out is never stored — it is derived from an issue row
 * with no `returned_at`. That way the two can't disagree.
 */
class IdCard extends Model
{
    use HasFactory, SoftDeletes;

    public const ACTIVE  = 'active';
    public const LOST    = 'lost';
    public const RETIRED = 'retired';

    /** Badge series. Separate physical stock, counted separately. */
    public const VISITOR   = 'visitor';
    public const INTERVIEW = 'interview';

    public const CATEGORIES = [
        self::VISITOR   => 'Visitor',
        self::INTERVIEW => 'Interview',
    ];

    protected $fillable = ['card_number', 'notes', 'status', 'category'];

    /**
     * Mirror the column defaults in PHP.
     *
     * Without this a freshly created card has an empty `status` on the
     * in-memory instance — the database default only applies to the stored
     * row — so isAvailable() returned false and the card silently refused to
     * be issued until it had been re-fetched. `category` is listed for the
     * same reason: a new card must know its own series before it is re-read.
     */
    protected $attributes = [
        'status'   => self::ACTIVE,
        'category' => self::VISITOR,
    ];

    public function issues(): HasMany
    {
        return $this->hasMany(IdCardIssue::class)->orderByDesc('issued_at');
    }

    /** The handover that hasn't been closed — i.e. who holds it now. */
    public function currentIssue(): HasOne
    {
        return $this->hasOne(IdCardIssue::class)->whereNull('returned_at')->latestOfMany('issued_at');
    }

    public function isOut(): bool
    {
        return (bool) $this->currentIssue;
    }

    public function isAvailable(): bool
    {
        return $this->status === self::ACTIVE && ! $this->isOut();
    }

    /** Cards that can be handed to the next guest. */
    public function scopeAvailable(Builder $q): Builder
    {
        return $q->where('status', self::ACTIVE)
                 ->whereDoesntHave('issues', fn ($i) => $i->whereNull('returned_at'));
    }

    /** Cards currently in someone's hand. */
    public function scopeOut(Builder $q): Builder
    {
        return $q->whereHas('issues', fn ($i) => $i->whereNull('returned_at'));
    }

    /** Limit to one badge series. */
    public function scopeOfCategory(Builder $q, ?string $category): Builder
    {
        return $category && array_key_exists($category, self::CATEGORIES)
            ? $q->where('category', $category)
            : $q;
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? 'Visitor';
    }

    public function isInterviewBadge(): bool
    {
        return $this->category === self::INTERVIEW;
    }

    /**
     * How much of each series is on hand.
     *
     * Reception needs this per series, not as one total: thirty spare visitor
     * badges are no help when the next arrival is a candidate.
     */
    public static function stockBySeries(): array
    {
        $rows = static::query()
            ->selectRaw('category, count(*) as total')
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as active', [self::ACTIVE])
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as lost', [self::LOST])
            ->groupBy('category')
            ->get()
            ->keyBy('category');

        $out = static::out()->selectRaw('category, count(*) as c')->groupBy('category')
            ->pluck('c', 'category');

        $stock = [];
        foreach (self::CATEGORIES as $key => $label) {
            $active = (int) ($rows[$key]->active ?? 0);
            $held   = (int) ($out[$key] ?? 0);

            $stock[$key] = [
                'label'     => $label,
                'total'     => (int) ($rows[$key]->total ?? 0),
                'out'       => $held,
                'available' => max($active - $held, 0),
                'lost'      => (int) ($rows[$key]->lost ?? 0),
            ];
        }

        return $stock;
    }

    /**
     * Hand this card to a guest.
     *
     * Returns null when it can't be given out — already with someone, marked
     * lost/retired, or the guest is holding another badge. Callers decide
     * whether that is worth surfacing; the front desk forms treat it as a
     * quiet no-op so a card clash never blocks saving the guest.
     */
    public function issueTo(Visit $visit, ?int $userId = null): ?IdCardIssue
    {
        if (! $this->isAvailable() || $visit->currentCardIssue) {
            return null;
        }

        return IdCardIssue::create([
            'id_card_id' => $this->id,
            'visit_id'   => $visit->id,
            'issued_at'  => now(),
            'issued_by'  => $userId ?? auth()->id(),
        ]);
    }

    public function statusLabel(): string
    {
        if ($this->status === self::LOST)    return 'Lost';
        if ($this->status === self::RETIRED) return 'Retired';

        return $this->isOut() ? 'Out' : 'Available';
    }

    /**
     * Expand a range like "001-050" into individual card numbers, preserving
     * zero padding. Anything that isn't a range comes back as a single card.
     */
    public static function expandRange(string $from, ?string $to = null): array
    {
        $from = trim($from);
        $to   = trim((string) $to);

        if ($to === '' || ! ctype_digit($from) || ! ctype_digit($to)) {
            return [$from];
        }

        $start = (int) $from;
        $end   = (int) $to;

        if ($end < $start) {
            [$start, $end] = [$end, $start];
        }

        // Cap the span so a typo can't try to create a million rows.
        $end = min($end, $start + 499);

        $width   = strlen($from);
        $numbers = [];

        for ($i = $start; $i <= $end; $i++) {
            $numbers[] = str_pad((string) $i, $width, '0', STR_PAD_LEFT);
        }

        return $numbers;
    }
}
