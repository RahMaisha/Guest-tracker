<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientVisit extends Model
{
    protected $fillable = [
        'client_id','created_by','visit_date','visiting_person','organization',
        'meeting_purpose','meeting_notes','next_step','followup_date','next_meeting_agenda',
    ];

    protected $casts = [
        'visit_date'     => 'date',
        'followup_date'  => 'date',
    ];

    public function client(): BelongsTo    { return $this->belongsTo(Client::class); }
    public function createdBy(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
