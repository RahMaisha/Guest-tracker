<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A member of staff a guest can be visiting.
 */
class Employee extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'designation', 'department', 'email', 'phone',
        'is_stakeholder', 'is_active', 'user_id',
    ];

    protected $casts = [
        'is_stakeholder' => 'boolean',
        'is_active'      => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Currently employed — the only people the front desk should be offered. */
    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    /** Receives visit requests and can accept or reject them. */
    public function scopeStakeholders(Builder $q): Builder
    {
        return $q->where('is_stakeholder', true);
    }

    /**
     * Name-and-title, matching the format the front desk has been typing.
     * Kept stable so historic free-text values still line up.
     */
    public function getFullLabelAttribute(): string
    {
        return $this->designation
            ? "{$this->name} — {$this->designation}"
            : $this->name;
    }

    /**
     * Shorthand the front desk has actually typed, mapped to the real person.
     *
     * Keys are matchKey() output. These are confirmed by the client — they are
     * not inferred, because a partial name like "Morgan" could in principle be
     * more than one person and a wrong link in a visitor log is worse than
     * none. Add here only when someone has confirmed the mapping.
     */
    public const NAME_ALIASES = [
        'morgan'                   => 'Morgan Lee',
        'harper'                   => 'Harper Cole',
        'meeting with riley'       => 'Riley',
    ];

    /**
     * Normalise a typed host name for comparison.
     *
     * Collapses dash and whitespace variants, and strips the honorifics the
     * front desk actually types — "Sam Rivera sir" is Sam Rivera.
     * Deterministic only: no fuzzy or partial matching, because attributing a
     * guest to the wrong host in a security log is worse than not linking.
     */
    public static function matchKey(string $value): string
    {
        $value = preg_replace('/[—–-]/u', '-', $value);
        $value = preg_replace('/\s+/u', ' ', $value);
        $value = trim($value);

        // Trailing honorific, with or without a preceding comma.
        $value = preg_replace('/[,\s]+(sir|madam|ma\'?am|vai|bhai|apa)\.?$/iu', '', $value);

        return mb_strtolower(trim($value));
    }

    /**
     * Split a "Name — Designation" string back into its parts.
     * Handles the em dash the existing records use, plus a plain hyphen.
     */
    public static function splitLabel(string $label): array
    {
        $parts = preg_split('/\s+[—–-]\s+/u', trim($label), 2);

        return [
            'name'        => trim($parts[0] ?? $label),
            'designation' => isset($parts[1]) ? trim($parts[1]) : null,
        ];
    }
}
