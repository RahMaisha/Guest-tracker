<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One handover of a badge: when it went out, to which visit, and — if it has
 * come back — when and to whom.
 */
class IdCardIssue extends Model
{
    use HasFactory;

    protected $fillable = [
        'id_card_id', 'visit_id', 'issued_at', 'issued_by', 'returned_at', 'returned_by',
    ];

    protected $casts = [
        'issued_at'   => 'datetime',
        'returned_at' => 'datetime',
    ];

    public function idCard(): BelongsTo     { return $this->belongsTo(IdCard::class); }
    public function visit(): BelongsTo      { return $this->belongsTo(Visit::class); }
    public function issuedBy(): BelongsTo   { return $this->belongsTo(User::class, 'issued_by'); }
    public function returnedBy(): BelongsTo { return $this->belongsTo(User::class, 'returned_by'); }

    public function isOut(): bool
    {
        return is_null($this->returned_at);
    }

    /** How long the card has been out, or was out. */
    public function heldForHumans(): string
    {
        // diffInMinutes returns a float in Carbon 3; intdiv() and % below
        // both need a real int or PHP raises a precision-loss deprecation.
        $mins = (int) $this->issued_at->diffInMinutes($this->returned_at ?? now());
        $h    = intdiv($mins, 60);
        $m    = $mins % 60;

        if ($h >= 24) {
            $d = intdiv($h, 24);
            return $d . ' day' . ($d > 1 ? 's' : '');
        }

        return $h ? "{$h}h {$m}m" : "{$m}m";
    }

    /** Who is holding it — the guest on the linked visit. */
    public function holderName(): string
    {
        return $this->visit?->client?->name ?? 'Unknown';
    }
}
