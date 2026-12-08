@extends('layouts.app')

@section('title', 'Attendance')
@section('topbar-title', 'Attendance')
@section('topbar-sub', $date->isToday() ? 'Today' : $date->format('d M Y'))

@section('content')

  <div class="stack">

  <div class="stat-grid">
    <div class="stat-card">
      <div class="stat-value is-success">{{ $inBuilding }}</div>
      <div class="stat-label">In the building</div>
    </div>
    <div class="stat-card">
      <div class="stat-value {{ $pending ? 'is-brand' : 'is-muted' }}">{{ $pending }}</div>
      <div class="stat-label">Waiting for approval</div>
    </div>
    <div class="stat-card">
      <div class="stat-value">{{ $visits->count() }}</div>
      <div class="stat-label">Arrivals {{ $date->isToday() ? 'today' : 'that day' }}</div>
    </div>
    <form method="GET" class="stat-card is-field">
      <input type="date" name="date" class="form-control is-compact" value="{{ $date->toDateString() }}"
             onchange="this.form.submit()"/>
    </form>
  </div>

  <div class="card">
    <div class="table-scroll">
      <table class="data-table">
        <thead>
          <tr>
            <th>Guest</th>
            <th>Visiting</th>
            <th>Status</th>
            <th>Card</th>
            <th>In</th>
            <th>Out</th>
            <th>Duration</th>
            <th class="th-actions-wide">Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse($visits as $visit)
            <tr>
              <td>
                {{-- A visit's client can be soft-deleted after the fact (Manage
                     Clients → delete). The name still needs to show — it's
                     historical fact — but the record itself is no longer
                     reachable, so don't link to a 404. --}}
                @if($visit->client->trashed())
                  {{ $visit->client->name }} <span class="text-muted">(archived)</span>
                @else
                  <a href="{{ route('clients.show', $visit->client) }}" class="guest-link">
                    {{ $visit->client->name }}
                  </a>
                @endif
                {{-- Screening has to reach the board the desk actually watches.
                     It only ever fired on the New Entry phone field before. --}}
                @if($visit->client->isFlagged())
                  <span class="badge badge-solid-red" title="{{ $visit->client->blacklist_reason }}">
                    <i class="ti ti-alert-triangle"></i>
                    {{ $visit->client->isFlagConfirmed() ? 'Watchlist' : 'Flagged' }}
                  </span>
                @endif
                @if($visit->isInterview())
                  <span class="badge badge-orange" title="Interview candidate">
                    <i class="ti ti-user-search"></i> Interview
                  </span>
                @endif
                @if($visit->accompanying_count)
                  <span class="badge badge-gray">+{{ $visit->accompanying_count }}</span>
                @endif
                @if($visit->isInterview() && $visit->interview_role)
                  <div class="list-row-meta">Role: {{ $visit->interview_role }}</div>
                @elseif($visit->purpose)
                  <div class="list-row-meta">{{ $visit->purpose }}</div>
                @endif
                @if($visit->client->isFlagged() && $visit->client->blacklist_reason)
                  <div class="list-row-meta flag-reason">{{ $visit->client->blacklist_reason }}</div>
                @endif
              </td>
              <td class="col-sm">
                @if($visit->is_walk_in)
                  <span class="badge badge-gray"><i class="ti ti-walk"></i> Visitor</span>
                @else
                  {{ $visit->hostLabel() }}
                @endif
              </td>
              <td>
                @switch($visit->status)
                  @case(\App\Models\Visit::CHECKED_IN)
                    <span class="badge badge-green"><i class="ti ti-door-enter"></i> In building</span>
                    @break
                  @case(\App\Models\Visit::PENDING)
                    <span class="badge badge-orange">Waiting for approval</span>
                    @break
                  @case(\App\Models\Visit::REJECTED)
                    <span class="badge badge-red">Rejected</span>
                    @break
                  @default
                    <span class="badge badge-gray">{{ $visit->statusLabel() }}</span>
                @endswitch
                @if($visit->wasOverridden())
                  <span class="badge badge-orange" title="{{ $visit->override_reason }}">
                    <i class="ti ti-alert-triangle"></i>
                  </span>
                @endif
              </td>
              <td>
                @if($visit->currentCardIssue)
                  <span class="badge badge-blue mono">
                    {{ $visit->currentCardIssue->idCard->card_number }}
                  </span>
                  <form method="POST" action="{{ route('id-cards.return', $visit->currentCardIssue) }}" class="inline-form">
                    @csrf @method('PATCH')
                    <button type="submit" class="btn btn-success btn-xs btn-icon" title="Card returned">
                      <i class="ti ti-check"></i>
                    </button>
                  </form>
                @elseif($visit->check_in_at && $availableCards->count())
                  {{-- Optional: the desk can skip this for anyone not given a badge. --}}
                  <form method="POST" action="{{ route('id-cards.issue', $visit) }}">
                    @csrf
                    <select name="id_card_id" class="form-control is-compact card-give" onchange="this.form.submit()">
                      <option value="">Give…</option>
                      @php $series = $availableCards->groupBy('category'); @endphp
                      @if($series->count() > 1)
                        @foreach($series as $seriesKey => $seriesCards)
                          <optgroup label="{{ \App\Models\IdCard::CATEGORIES[$seriesKey] ?? 'Visitor' }}">
                            @foreach($seriesCards as $card)
                              <option value="{{ $card->id }}">{{ $card->card_number }}</option>
                            @endforeach
                          </optgroup>
                        @endforeach
                      @else
                        @foreach($availableCards as $card)
                          <option value="{{ $card->id }}">{{ $card->card_number }}</option>
                        @endforeach
                      @endif
                    </select>
                  </form>
                @else
                  <span class="col-blank">—</span>
                @endif
              </td>
              <td class="col-mono">{{ $visit->check_in_at?->format('h:i A') ?: '—' }}</td>
              <td class="col-mono">{{ $visit->check_out_at?->format('h:i A') ?: '—' }}</td>
              <td class="col-muted">{{ $visit->dwellForHumans() ?: '—' }}</td>
              <td class="col-actions">
                <div class="action-group">
                  {{-- Check-in stamps the current time, so it is only offered
                       on today's board; a past day is a read-only record. --}}
                  @if(! $visit->check_in_at && $visit->status !== \App\Models\Visit::REJECTED && $date->isToday())
                    <form method="POST" action="{{ route('visits.checkIn', $visit) }}">
                      @csrf @method('PATCH')
                      @if($visit->isPending())
                        <input type="hidden" name="override_reason" value="Admitted before host responded">
                      @endif
                      @php
                        // Warn, never block — the same rule the duplicate check follows.
                        $warn = $visit->client->isFlagged()
                            ? 'This guest is on the watchlist.\n\n'
                              . addslashes($visit->client->blacklist_reason ?: 'No reason recorded.')
                              . '\n\nCheck them in anyway?'
                            : ($visit->isPending()
                                ? 'The host has not responded yet. Check this guest in anyway?\n\nThis will be recorded.'
                                : null);
                      @endphp
                      <button type="submit" class="btn btn-success btn-sm"
                              @if($warn) onclick="return confirm('{{ $warn }}');" @endif>
                        <i class="ti ti-door-enter"></i> Check in
                      </button>
                    </form>
                  @elseif($visit->check_in_at && ! $visit->check_out_at)
                    <form method="POST" action="{{ route('visits.checkOut', $visit) }}">
                      @csrf @method('PATCH')
                      <button type="submit" class="btn btn-secondary btn-sm"><i class="ti ti-door-exit"></i> Check out</button>
                    </form>
                  @else
                    <span class="col-blank">—</span>
                  @endif
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="8">
              <div class="empty-state is-compact">
                <i class="ti ti-door"></i>
                <h3>No arrivals logged</h3>
                <p>
                  Log a visit from a guest's record, or
                  <a href="{{ route('clients.create') }}">add a new guest</a>.
                </p>
              </div>
            </td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

  </div>{{-- /.stack --}}

  <style>
    .guest-link{font-weight:600;color:var(--ink);text-decoration:none;}
    .guest-link:hover{color:var(--brand);}
    .flag-reason{color:var(--danger);}
    .inline-form{display:inline;}
    .card-give{width:76px;}
    .col-blank{font-size:var(--fs-xs);color:var(--ink-4);}
  </style>

@endsection
