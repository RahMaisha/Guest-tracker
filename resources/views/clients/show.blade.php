@extends('layouts.app')

@section('title', $client->name)
@section('topbar-title', 'Guest Record')
@section('topbar-sub', $client->name)

@section('topbar-actions')
    <a href="{{ route('clients.index') }}" class="btn btn-secondary btn-sm">
        <i class="ti ti-arrow-left"></i> <span class="btn-text">Back</span>
    </a>
    {{-- Primary action for a returning guest: one click, from anywhere on the page. --}}
    <form method="POST" action="{{ route('visits.store', $client) }}" class="inline-form">
        @csrf
        <input type="hidden" name="host_id" value="{{ $client->host_id }}">
        <input type="hidden" name="visiting_person" value="{{ $client->visiting_person }}">
        <input type="hidden" name="organization" value="{{ $client->organization }}">
        <button type="submit" class="btn btn-primary btn-sm" title="Log this guest as arriving now"
            @if($client->isFlagged())
                onclick="return confirm('This guest is on the watchlist.\n\n{{ addslashes($client->blacklist_reason ?: 'No reason recorded.') }}\n\nLog their arrival anyway?');"
            @endif>
            <i class="ti ti-door-enter"></i> <span class="btn-text">Arriving Now</span>
        </button>
    </form>
    <button type="button" class="btn btn-secondary btn-sm" onclick="openModal('logVisitModal')">
        <i class="ti ti-plus"></i> <span class="btn-text">Log Visit</span>
    </button>
    <a href="{{ route('clients.edit', $client) }}" class="btn btn-secondary btn-sm">
        <i class="ti ti-pencil"></i> <span class="btn-text">Edit</span>
    </a>
    <button onclick="window.print()" class="btn btn-secondary btn-sm">
        <i class="ti ti-printer"></i> <span class="btn-text">Print</span>
    </button>
    @if($client->is_regular)
        <form method="POST" action="{{ route('regulars.untag', $client) }}" class="inline-form">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-secondary btn-sm" title="Remove regular tag">
                <i class="ti ti-star-off"></i> <span class="btn-text">Untag</span>
            </button>
        </form>
    @else
        <form method="POST" action="{{ route('regulars.tag', $client) }}" class="inline-form">
            @csrf @method('PATCH')
            <button type="submit" class="btn btn-secondary btn-sm" title="Mark as a regular visitor">
                <i class="ti ti-star"></i> <span class="btn-text">Regular</span>
            </button>
        </form>
    @endif
    @unless($client->isFlagged())
        <button type="button" class="btn btn-secondary btn-sm" onclick="openModal('flagModal')">
            <i class="ti ti-flag"></i> <span class="btn-text">Flag</span>
        </button>
    @endunless
    @if(auth()->user()->isAdmin())
        <button type="button" class="btn btn-danger btn-sm"
                onclick="confirmDelete('{{ route('clients.destroy', $client) }}', '{{ addslashes($client->name) }}')">
            <i class="ti ti-trash"></i> <span class="btn-text">Delete</span>
        </button>
    @endif
@endsection

@section('content')
<div class="page-form stack">

  {{-- Watchlist banner. Sits above everything so it cannot be scrolled past. --}}
  @if($client->isFlagged())
    <div class="banner banner-danger">
      <i class="ti ti-alert-triangle"></i>
      <div class="banner-main">
        <div class="banner-title">
          {{ $client->isFlagConfirmed() ? 'On the watchlist' : 'Flagged — awaiting admin confirmation' }}
        </div>
        @if($client->blacklist_reason)
          <div class="banner-body">{{ $client->blacklist_reason }}</div>
        @endif
        <div class="banner-meta">
          Raised by {{ $client->blacklistedBy?->name ?? 'unknown' }}
          {{ $client->blacklisted_at?->format('d M Y, h:i A') }}
          @if($client->isFlagConfirmed() && $client->blacklistConfirmedBy)
            · confirmed by {{ $client->blacklistConfirmedBy->name }}
          @endif
        </div>
      </div>
      {{-- Confirm/Remove open to any staff since 2026-08-09 — see
           BlacklistController::confirm() for why that changes what this
           banner means. --}}
      <div class="banner-actions">
        @unless($client->isFlagConfirmed())
          <form method="POST" action="{{ route('blacklist.confirm', $client) }}">
            @csrf @method('PATCH')
            <button type="submit" class="btn btn-danger btn-sm">Confirm</button>
          </form>
        @endunless
        <form method="POST" action="{{ route('blacklist.clear', $client) }}"
              onsubmit="return confirm('Remove {{ addslashes($client->name) }} from the watchlist?');">
          @csrf @method('PATCH')
          <button type="submit" class="btn btn-secondary btn-sm">Remove</button>
        </form>
      </div>
    </div>
  @endif

  {{-- Header --}}
  <div class="card">
    <div class="card-body guest-head">
      <div class="avatar-lg">{{ strtoupper(substr($client->name, 0, 1)) }}</div>
      <div class="guest-head-main">
        <div class="guest-name">{{ $client->name }}</div>
        @if($client->contact)
          <div class="guest-contact">{{ $client->contact }}</div>
        @endif
        @if($client->designation)
          <div class="guest-designation">{{ $client->designation }}</div>
        @endif
        <div class="badge-row">
          @if($client->gender === 'Female')
            <span class="badge badge-pink">Female</span>
          @elseif($client->gender === 'Male')
            <span class="badge badge-blue">Male</span>
          @elseif($client->gender)
            <span class="badge badge-gray">{{ $client->gender }}</span>
          @endif
          @if($client->isRegular())
            <span class="badge badge-blue" title="{{ $client->is_regular ? 'Tagged by staff' : $client->recentVisitCount() . ' visits recently' }}">
              <i class="ti ti-star"></i> Regular
            </span>
          @endif
          @if($client->industry)
            <span class="badge badge-orange">{{ $client->industry }}</span>
          @endif
          @if($client->age)
            <span class="badge badge-gray">Age {{ $client->age }}</span>
          @endif
          @if($client->organization)
            <span class="badge badge-blue"><i class="ti ti-building"></i> {{ $client->organization }}</span>
          @endif
          @if($client->followup_date)
            @if($client->isFollowupCompleted())
              <span class="badge badge-green">
                <i class="ti ti-circle-check"></i>
                Follow-up done
              </span>
            @else
              @php $overdue = $client->isFollowupOverdue(); $soon = $client->isFollowupSoon(); @endphp
              <span class="badge {{ $overdue ? 'badge-red' : ($soon ? 'badge-orange' : 'badge-green') }}">
                <i class="ti ti-calendar-due"></i>
                Follow-up: {{ $client->followup_date->format('d M Y') }}
                @if($overdue) (Overdue) @elseif($soon) (Soon) @endif
              </span>
            @endif
          @endif
        </div>
      </div>
      <div class="guest-head-aside">
        <div class="list-row-meta">First visit</div>
        <div class="mono guest-first-date">{{ $client->intake_at->format('d M Y') }}</div>
        <div class="mono list-row-meta">{{ $client->intake_at->format('h:i A') }}</div>
        @if($client->createdBy)
          <div class="list-row-meta">By {{ $client->createdBy->name }}</div>
        @endif
      </div>
    </div>
  </div>

  {{-- Visit History --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-history"></i>
      <span class="card-title">Visit History <span class="card-sub">({{ $client->visits->count() }})</span></span>
      <button type="button" class="btn btn-primary btn-sm" onclick="openModal('logVisitModal')">
        <i class="ti ti-plus"></i> Add a Visit
      </button>
    </div>
    <div class="card-body">
      @forelse($client->visits as $visit)
        <div class="visit-entry">
          <div class="visit-entry-head">
            <div>
              <span class="visit-date">{{ $visit->visit_date->format('d M Y') }}</span>
              @if($visit->check_in_at)
                <span class="visit-tag mono">
                  {{ $visit->check_in_at->format('h:i A') }}@if($visit->check_out_at) – {{ $visit->check_out_at->format('h:i A') }}@endif
                </span>
              @endif
              @if(! $visit->is_walk_in && $visit->hostLabel() !== '—')
                <span class="visit-tag"><i class="ti ti-user"></i> {{ $visit->hostLabel() }}</span>
              @endif
              @if($visit->organization)
                <span class="visit-tag"><i class="ti ti-building"></i> {{ $visit->organization }}</span>
              @endif
              @if($visit->isInterview())
                <span class="badge badge-orange">
                  <i class="ti ti-user-search"></i> Interview{{ $visit->interview_role ? ' — ' . $visit->interview_role : '' }}
                </span>
              @endif
              @if($visit->isInBuilding())
                <span class="badge badge-green"><i class="ti ti-door-enter"></i> In building</span>
              @elseif($visit->status === \App\Models\Visit::PENDING)
                <span class="badge badge-orange">Waiting for approval</span>
              @elseif($visit->status === \App\Models\Visit::REJECTED)
                <span class="badge badge-red">Rejected</span>
              @endif
            </div>
            {{-- Any staff member can undo one dated today — e.g. an accidental
                 tap on the wrong person from Regulars. Anything older is
                 admin-only, so this isn't a general way to edit history. --}}
            @if(auth()->user()->isAdmin() || $visit->visit_date->isToday())
              <form method="POST" action="{{ route('clients.visits.destroy', [$client, $visit]) }}"
                    onsubmit="return confirm('Delete this visit entry? This cannot be undone.');">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-danger btn-xs btn-icon" title="Undo this visit">
                  <i class="ti ti-trash"></i>
                </button>
              </form>
            @endif
          </div>
          @if($visit->is_walk_in || $visit->purpose === \App\Http\Controllers\ClientController::VISITOR)
            <div class="visit-line"><span class="badge badge-gray"><i class="ti ti-walk"></i> Visitor</span></div>
          @elseif($visit->purpose)
            <div class="visit-line"><strong>Purpose:</strong> {{ $visit->purpose }}</div>
          @endif
          @if($visit->meeting_notes)
            <div class="visit-line"><strong>Notes:</strong> {{ $visit->meeting_notes }}</div>
          @endif
          @if($visit->next_step)
            <div class="visit-line"><strong>Next step:</strong> {{ $visit->next_step }}</div>
          @endif
          @if($visit->followup_date)
            <div class="visit-line is-muted">
              <i class="ti ti-calendar-due"></i>
              Follow-up set for {{ $visit->followup_date->format('d M Y') }}
            </div>
          @endif
          <div class="list-row-meta is-faint">Logged by {{ $visit->createdBy?->name ?? '—' }}</div>
        </div>
      @empty
        <div class="empty-state is-compact">
          <p>No visits yet — use <strong>Add a Visit</strong> when they arrive.</p>
        </div>
      @endforelse
    </div>
  </div>

  {{-- Contact Details --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-id-badge"></i>
      <span class="card-title">Contact Details</span>
    </div>
    <div class="card-body">
      <div class="detail-grid">
        <div class="detail-field">
          <div class="detail-lbl">Phone</div>
          <div class="detail-val mono">{{ $client->phone ?: '—' }}</div>
        </div>
        <div class="detail-field">
          <div class="detail-lbl">Referred By</div>
          <div class="detail-val">{{ $client->referral ?: '—' }}</div>
        </div>
        <div class="detail-field">
          <div class="detail-lbl">Type of Guest</div>
          <div class="detail-val">{{ $client->industry ?: '—' }}</div>
        </div>
        <div class="detail-field">
          <div class="detail-lbl">Designation</div>
          <div class="detail-val">{{ $client->designation ?: '—' }}</div>
        </div>
        <div class="detail-field col-span-2">
          <div class="detail-lbl">Address</div>
          <div class="detail-val">{{ $client->address ?: '—' }}</div>
        </div>
      </div>
    </div>
  </div>

  {{-- Visit Details --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-building"></i>
      <span class="card-title">First Visit</span>
      <span class="card-sub">
        {{ $client->intake_at->format('d M Y') }} · later visits are in the log above
      </span>
    </div>
    <div class="card-body">
      <div class="detail-grid">
        <div class="detail-field">
          <div class="detail-lbl">Visiting</div>
          <div class="detail-val">{{ $client->visiting_person ?: '—' }}</div>
        </div>
        <div class="detail-field">
          <div class="detail-lbl">Organization</div>
          <div class="detail-val">{{ $client->organization ?: '—' }}</div>
        </div>
      </div>
      <div class="detail-field">
        <div class="detail-lbl">Meeting Purpose</div>
        <div class="detail-val">{{ $client->meeting_purpose ?: '—' }}</div>
      </div>
    </div>
  </div>

  {{-- Engagement --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-notes"></i>
      <span class="card-title">Profile &amp; Background</span>
    </div>
    <div class="card-body">
      <div class="detail-field">
        <div class="detail-lbl">Primary Goal</div>
        <div class="detail-val">{{ $client->goal ?: '—' }}</div>
      </div>
      <div class="detail-field">
        <div class="detail-lbl">Current Challenges</div>
        <div class="detail-val">{{ $client->challenges ?: '—' }}</div>
      </div>
      <div class="detail-field">
        <div class="detail-lbl">Previous History</div>
        <div class="detail-val">{{ $client->history ?: '—' }}</div>
      </div>
    </div>
  </div>

  {{-- Meeting Outcome --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-clipboard-check"></i>
      <span class="card-title">First Visit — Outcome</span>
      <span class="card-sub">
        Notes from later visits are in the log above
      </span>
    </div>
    <div class="card-body">
      <div class="detail-field">
        <div class="detail-lbl">Meeting Notes / Highlights</div>
        <div class="detail-val">{{ $client->meeting_notes ?: '—' }}</div>
      </div>
      <div class="detail-field">
        <div class="detail-lbl">Next Step</div>
        <div class="detail-val">{{ $client->next_step ?: '—' }}</div>
      </div>
      <div class="detail-grid">
        <div class="detail-field">
          <div class="detail-lbl">Follow-up Date</div>
          <div class="detail-val followup-row">
            @if($client->followup_date)
              <span>
                {{ $client->followup_date->format('d M Y') }}
                @if($client->isFollowupCompleted())
                  <span class="followup-state is-done">Done</span>
                @elseif($client->isFollowupOverdue())
                  <span class="followup-state is-overdue">Overdue</span>
                @elseif($client->isFollowupSoon())
                  <span class="followup-state is-soon">Soon</span>
                @endif
              </span>

              @if($client->isFollowupCompleted())
                <form method="POST" action="{{ route('clients.followup.reopen', $client) }}" class="inline-form">
                  @csrf @method('PATCH')
                  <button type="submit" class="btn btn-secondary btn-xs">
                    <i class="ti ti-arrow-back-up"></i> Reopen
                  </button>
                </form>
              @else
                <form method="POST" action="{{ route('clients.followup.complete', $client) }}" class="inline-form">
                  @csrf @method('PATCH')
                  <button type="submit" class="btn btn-success btn-xs">
                    <i class="ti ti-check"></i> Mark Complete
                  </button>
                </form>
                <button type="button" class="btn btn-secondary btn-xs" onclick="openModal('postponeModal')">
                  <i class="ti ti-calendar-time"></i> Edit Date
                </button>
                <form method="POST" action="{{ route('clients.followup.cancel', $client) }}" class="inline-form"
                      onsubmit="return confirm('Cancel this follow-up? It will stop showing as due and no more reminders will be sent for it.');">
                  @csrf @method('PATCH')
                  <button type="submit" class="btn btn-danger btn-xs">
                    <i class="ti ti-x"></i> Cancel
                  </button>
                </form>
              @endif
            @else —
            @endif
          </div>
        </div>
        <div class="detail-field">
          <div class="detail-lbl">Recorded By</div>
          <div class="detail-val">{{ $client->createdBy?->name ?? '—' }}</div>
        </div>
      </div>
      <div class="detail-field">
        <div class="detail-lbl">Next Meeting Agenda</div>
        <div class="detail-val">{{ $client->next_meeting_agenda ?: '—' }}</div>
      </div>
    </div>
  </div>


  {{-- Postpone / Edit Follow-up Date modal --}}
  @if($client->followup_date)
    <div id="postponeModal" class="modal">
      <div class="modal-backdrop" onclick="closeModal('postponeModal')"></div>
      <div class="modal-panel">
        <div class="modal-title">Edit Follow-up Date</div>
        <div class="modal-sub">Currently set for {{ $client->followup_date->format('d M Y') }}. Reminders will reset for the new date.</div>
        <form method="POST" action="{{ route('clients.followup.postpone', $client) }}">
          @csrf @method('PATCH')
          <div class="detail-field">
            <div class="detail-lbl">New Follow-up Date</div>
            <input type="date" name="new_followup_date" class="form-control"
                   value="{{ $client->followup_date->format('Y-m-d') }}" required/>
          </div>
          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" onclick="closeModal('postponeModal')">Cancel</button>
            <button type="submit" class="btn btn-primary">Save</button>
          </div>
        </form>
      </div>
    </div>
  @endif

  {{-- Add a Visit modal --}}
  <div id="logVisitModal" class="modal">
    <div class="modal-backdrop" onclick="closeModal('logVisitModal')"></div>
    <div class="modal-panel is-wide">
      <div class="modal-title">Add a Visit — {{ $client->name }}</div>
      <form method="POST" action="{{ route('clients.visits.store', $client) }}">
        @csrf
        <div class="detail-field">
          <div class="detail-lbl">Visit Date</div>
          {{-- Defaults to the day the visit is saved. Only send a value when
               the front desk deliberately back-dates it. --}}
          <div id="visitAutoDate" class="autoset" @if(old('visit_date')) hidden @endif>
            <i class="ti ti-calendar-check"></i>
            <div class="autoset-body">
              <div class="autoset-now">Today — {{ now()->format('d M Y') }}</div>
              <div class="autoset-sub">Set automatically</div>
            </div>
            <button type="button" class="autoset-btn" onclick="setVisitDateManual(true)">Change</button>
          </div>
          <div id="visitManualDate" @unless(old('visit_date')) hidden @endunless>
            <input type="date" name="visit_date" id="visitDateInput" class="form-control"
                   value="{{ old('visit_date', now()->format('Y-m-d')) }}"
                   @unless(old('visit_date')) disabled @endunless />
            <div class="form-hint">
              <a href="#" onclick="setVisitDateManual(false); return false;">Use today instead</a>
            </div>
          </div>
        </div>
        {{-- The interview channel. Same form, same desk — ticking this tags
             the visit so it lands on the Interviews screen and stays out of
             guest totals. --}}
        <label class="justvisit-toggle">
          <input type="checkbox" name="visit_type" value="{{ \App\Models\Visit::TYPE_INTERVIEW }}"
                 id="interviewToggle" onchange="toggleInterview(this.checked)"
                 {{ old('visit_type') === \App\Models\Visit::TYPE_INTERVIEW ? 'checked' : '' }}/>
          <span>This is an interview — the guest is a candidate</span>
        </label>

        <div class="detail-field" id="interviewRoleField" @unless(old('visit_type') === \App\Models\Visit::TYPE_INTERVIEW) hidden @endunless>
          <div class="detail-lbl">Role Applied For</div>
          <input type="text" name="interview_role" class="form-control" list="interview-role-opts"
                 value="{{ old('interview_role') }}" placeholder="e.g. Sales Executive"
                 @unless(old('visit_type') === \App\Models\Visit::TYPE_INTERVIEW) disabled @endunless/>
          <datalist id="interview-role-opts">
            @foreach($interviewRoles ?? [] as $r)
              <option value="{{ $r }}"/>
            @endforeach
          </datalist>
          <div class="form-hint">Used to count candidates per role on the Interviews screen.</div>
        </div>

        {{-- Nobody to meet? One click clears the host fields and labels the
             visit, instead of leaving the front desk to type it out. --}}
        <label class="justvisit-toggle">
          <input type="checkbox" id="justVisitToggle" onchange="toggleJustVisit(this.checked)"/>
          <span>Just visiting — no one in particular to meet</span>
        </label>

        <div id="hostFields">
          <div class="form-grid">
            <div class="detail-field">
              <div class="detail-lbl">Visiting Person</div>
              <input type="text" name="visiting_person" id="visitPerson" class="form-control" value="{{ old('visiting_person', $client->visiting_person) }}"/>
            </div>
            <div class="detail-field">
              <div class="detail-lbl">Organization</div>
              <input type="text" name="organization" id="visitOrg" class="form-control" value="{{ old('organization', $client->organization) }}"/>
            </div>
          </div>
        </div>
        <div class="detail-field">
          <div class="detail-lbl">Meeting Purpose</div>
          <input type="text" name="meeting_purpose" id="visitPurpose" class="form-control" value="{{ old('meeting_purpose') }}"/>
        </div>

        <div class="form-grid">
          <x-card-picker :cards="$availableCards" :selected="old('id_card_id')" />
        </div>
        <div class="detail-field">
          <div class="detail-lbl">Meeting Notes</div>
          <textarea name="meeting_notes" class="form-control">{{ old('meeting_notes') }}</textarea>
        </div>
        <div class="detail-field">
          <div class="detail-lbl">Next Step</div>
          <textarea name="next_step" class="form-control">{{ old('next_step') }}</textarea>
        </div>
        <div class="detail-field">
          <div class="detail-lbl">Next Follow-up Date</div>
          <input type="date" name="followup_date" class="form-control" value="{{ old('followup_date') }}"/>
        </div>
        <div class="detail-field">
          <div class="detail-lbl">Next Meeting Agenda</div>
          <textarea name="next_meeting_agenda" class="form-control">{{ old('next_meeting_agenda') }}</textarea>
        </div>
        <div class="modal-actions">
          <button type="button" class="btn btn-secondary" onclick="closeModal('logVisitModal')">Cancel</button>
          <button type="submit" class="btn btn-primary">Save Visit</button>
        </div>
      </form>
    </div>
  </div>

  {{-- Raise a watchlist flag --}}
  <div id="flagModal" class="modal">
    <div class="modal-backdrop" onclick="closeModal('flagModal')"></div>
    <div class="modal-panel">
      <div class="modal-title is-danger">
        Add {{ $client->name }} to the watchlist
      </div>
      <div class="modal-sub">
        @if(auth()->user()->isAdmin())
          This takes effect immediately.
        @else
          This flags them straight away; an admin confirms it afterwards.
        @endif
      </div>
      <form method="POST" action="{{ route('blacklist.flag', $client) }}">
        @csrf
        <label class="form-label">What happened? <span class="req">*</span></label>
        <textarea name="reason" class="form-control" required
                  placeholder="e.g. Refused to leave reception, abusive to staff on 4 Aug"></textarea>
        <div class="form-hint">
          Reception is warned automatically next time this number or name comes up.
        </div>
        <div class="modal-actions">
          <button type="button" class="btn btn-secondary" onclick="closeModal('flagModal')">Cancel</button>
          <button type="submit" class="btn btn-danger">Add to watchlist</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    // Visit date is stamped server-side on save. This only reveals the picker
    // when someone is deliberately back-dating a visit; while hidden the input
    // stays disabled so nothing is submitted.
    function setVisitDateManual(on) {
      const input = document.getElementById('visitDateInput');
      document.getElementById('visitAutoDate').hidden   = on;
      document.getElementById('visitManualDate').hidden = !on;
      input.disabled = !on;
      if (on) input.focus();
    }

    // Interview tick reveals the role field. The role is only meaningful for
    // a candidate, so it is disabled while hidden and nothing is submitted.
    function toggleInterview(on) {
      const field = document.getElementById('interviewRoleField');
      field.hidden = !on;
      field.querySelector('input').disabled = !on;
      if (on) field.querySelector('input').focus();
    }

    // "Just visiting" — hide the host fields and pre-fill the purpose, so the
    // whole entry is two clicks. The server applies the same label if these
    // are left empty, so the record is correct either way.
    function toggleJustVisit(on) {
      const purpose = document.getElementById('visitPurpose');
      document.getElementById('hostFields').style.display = on ? 'none' : '';
      document.getElementById('visitPerson').disabled = on;
      document.getElementById('visitOrg').disabled    = on;

      if (on) {
        purpose._prev = purpose.value;
        purpose.value = @json(\App\Http\Controllers\ClientController::VISITOR);
      } else if (purpose._prev !== undefined) {
        purpose.value = purpose._prev;
      }
    }
  </script>

  {{-- Contact Information --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-address-book"></i>
      <span class="card-title">Contact Information</span>
    </div>
    <div class="card-body">
      <div class="eyebrow">Client</div>
      <div class="detail-grid">
        <div class="detail-field">
          <div class="detail-lbl">Mobile</div>
          <div class="detail-val mono">{{ $client->client_mobile ?: '—' }}</div>
        </div>
        <div class="detail-field">
          <div class="detail-lbl">Email</div>
          <div class="detail-val">
            @if($client->client_email)
              <a href="mailto:{{ $client->client_email }}">{{ $client->client_email }}</a>
            @else —
            @endif
          </div>
        </div>
      </div>
      <div class="divider"></div>
      <div class="eyebrow">Organization</div>
      <div class="detail-grid">
        <div class="detail-field">
          <div class="detail-lbl">Phone</div>
          <div class="detail-val mono">{{ $client->org_phone ?: '—' }}</div>
        </div>
        <div class="detail-field">
          <div class="detail-lbl">Email</div>
          <div class="detail-val">
            @if($client->org_email)
              <a href="mailto:{{ $client->org_email }}">{{ $client->org_email }}</a>
            @else —
            @endif
          </div>
        </div>
      </div>
    </div>
  </div>

</div>

<style>
  /* ── Record header ── */
  .guest-head{display:flex;align-items:center;gap:var(--s-4);}
  .guest-head-main{flex:1;min-width:0;}
  .guest-name{font-size:var(--fs-xl);font-weight:700;color:var(--ink);letter-spacing:-.3px;}
  .guest-contact{font-size:var(--fs-sm);color:var(--ink-3);margin-top:2px;}
  .guest-designation{font-size:var(--fs-sm);color:var(--ink-2);margin-top:2px;font-weight:500;}
  .badge-row{display:flex;gap:var(--s-1);flex-wrap:wrap;margin-top:var(--s-2);}
  .guest-head-aside{text-align:right;flex-shrink:0;}
  .guest-first-date{font-size:var(--fs-sm);color:var(--ink-2);}
  @media(max-width:600px){
    .guest-head{flex-wrap:wrap;}
    .guest-head-aside{text-align:left;width:100%;}
  }

  /* ── One entry in the visit log ── */
  .visit-entry{padding:var(--s-3) 0;border-bottom:1px solid var(--border-light);}
  .visit-entry:last-child{border-bottom:none;}
  .visit-entry-head{display:flex;align-items:flex-start;justify-content:space-between;gap:var(--s-2);margin-bottom:var(--s-1);}
  .visit-date{font-size:var(--fs-md);font-weight:700;color:var(--ink);}
  .visit-tag{font-size:var(--fs-sm);color:var(--ink-3);margin-left:var(--s-1);}
  .visit-tag .ti{font-size:var(--ic-xs);}
  .visit-line{font-size:var(--fs-sm);color:var(--ink-2);margin-bottom:var(--s-1);white-space:pre-line;}
  .visit-line.is-muted{color:var(--ink-3);}

  /* ── Follow-up controls ── */
  .followup-row{display:flex;align-items:center;gap:var(--s-2);flex-wrap:wrap;}
  .followup-state{font-size:var(--fs-xs);margin-left:var(--s-1);}
  .followup-state.is-done{color:var(--success);}
  .followup-state.is-overdue{color:var(--danger);}
  .followup-state.is-soon{color:var(--warning);}
  .inline-form{display:inline;}

  /* ── "Set automatically" date row, mirrored on the New Entry form ── */
  .autoset{display:flex;align-items:center;gap:var(--s-2);padding:9px 11px;
           border:1.5px solid var(--border);border-radius:var(--r-sm);background:var(--surface-2);}
  .autoset > .ti{font-size:var(--ic-lg);color:var(--brand);flex-shrink:0;}
  .autoset-body{flex:1;min-width:0;}
  .autoset-now{font-size:var(--fs-md);font-weight:700;color:var(--ink);}
  .autoset-sub{font-size:var(--fs-xs);color:var(--ink-3);margin-top:1px;}
  .autoset-btn{flex-shrink:0;background:none;border:1px solid var(--border);border-radius:var(--r-sm);
               padding:var(--s-1) 9px;font-family:inherit;font-size:var(--fs-sm);font-weight:600;
               color:var(--ink-2);cursor:pointer;transition:all var(--t);}
  .autoset-btn:hover{background:var(--surface);border-color:var(--brand);color:var(--brand);}

  .justvisit-toggle{display:flex;align-items:center;gap:var(--s-2);padding:9px 11px;margin-bottom:var(--s-3);
                    border:1.5px solid var(--border);border-radius:var(--r-sm);background:var(--surface-2);
                    cursor:pointer;font-size:var(--fs-md);font-weight:600;color:var(--ink-2);user-select:none;}
  .justvisit-toggle:hover{border-color:var(--brand);color:var(--brand);}
  .justvisit-toggle input{width:16px;height:16px;accent-color:var(--brand);cursor:pointer;flex-shrink:0;}

  /* Printing a record drops the two-column split so nothing is clipped.
     The rest of the print rules live in the layout. */
  @media print{
    .detail-grid{grid-template-columns:1fr;}
    .detail-grid > .detail-field{padding-left:0;padding-right:0;border-left:none;}
    .visit-entry{break-inside:avoid;page-break-inside:avoid;}
  }
</style>
@endsection
