@extends('layouts.app')

@section('title', 'My Guests')
@section('topbar-title', 'My Guests')
@section('topbar-sub', $scopeToSelf ? $employee->name : 'All stakeholders')

@section('content')

  <div class="stack">

  {{-- Pending requests. The front desk sends these; one tap decides. --}}
  <div class="card {{ $pending->count() ? 'is-brand' : '' }}">
    <div class="card-header">
      <i class="ti ti-bell"></i>
      <span class="card-title">
        Waiting for you
        @if($pending->count())
          <span class="badge badge-blue">{{ $pending->count() }}</span>
        @endif
      </span>
    </div>
    <div class="card-body is-flush">
      @forelse($pending as $visit)
        <div class="list-row">
          <div class="list-row-av">{{ strtoupper(substr($visit->client->name, 0, 1)) }}</div>

          <div class="list-row-main">
            <div class="list-row-title">
              {{ $visit->client->name }}
              @if($visit->accompanying_count)
                <span class="badge badge-gray">+{{ $visit->accompanying_count }} with them</span>
              @endif
            </div>
            <div class="list-row-meta">
              @if($visit->client->designation){{ $visit->client->designation }}@endif
              @if($visit->organization) · {{ $visit->organization }}@endif
              @if($visit->client->phone) · <span class="mono">{{ $visit->client->phone }}</span>@endif
            </div>
            @if($visit->purpose)
              <div class="list-row-body"><strong>Purpose:</strong> {{ $visit->purpose }}</div>
            @endif
            <div class="list-row-meta is-faint">
              <i class="ti ti-clock"></i>
              Requested {{ $visit->created_at->diffForHumans() }}
              @if($visit->requestedBy) by {{ $visit->requestedBy->name }}@endif
              @if($visit->check_in_at)
                · <span class="at-reception">already at reception</span>
              @endif
            </div>
          </div>

          <div class="list-row-actions">
            @unless($visit->client->trashed())
              <a href="{{ route('clients.show', $visit->client) }}" class="btn btn-secondary btn-sm" title="See full guest record">
                <i class="ti ti-eye"></i> <span class="btn-text">View</span>
              </a>
            @endunless
            <form method="POST" action="{{ route('visits.approve', $visit) }}">
              @csrf @method('PATCH')
              <button type="submit" class="btn btn-success btn-sm"><i class="ti ti-check"></i> Accept</button>
            </form>
            <button type="button" class="btn btn-danger btn-sm"
                    onclick="openReject('{{ route('visits.reject', $visit) }}', '{{ addslashes($visit->client->name) }}')">
              <i class="ti ti-x"></i> Reject
            </button>
          </div>
        </div>
      @empty
        <div class="empty-state is-compact">
          <i class="ti ti-inbox"></i>
          <p>Nothing waiting on you right now.</p>
        </div>
      @endforelse
    </div>
  </div>

  {{-- Currently in the building --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-door-enter"></i>
      <span class="card-title">In the building
        <span class="card-sub">({{ $inBuilding->count() }})</span>
      </span>
    </div>
    <div class="card-body is-flush">
      @forelse($inBuilding as $visit)
        <div class="list-row is-center">
          <div class="list-row-av is-success">{{ strtoupper(substr($visit->client->name,0,1)) }}</div>
          <div class="list-row-main">
            <div class="list-row-title">{{ $visit->client->name }}</div>
            <div class="list-row-meta">
              In since {{ $visit->check_in_at->format('h:i A') }} · {{ $visit->dwellForHumans() }}
            </div>
          </div>
          <div class="list-row-actions">
            @unless($visit->client->trashed())
              <a href="{{ route('clients.show', $visit->client) }}" class="btn btn-secondary btn-sm">
                <i class="ti ti-eye"></i> <span class="btn-text">View</span>
              </a>
            @endunless
            <form method="POST" action="{{ route('visits.checkOut', $visit) }}">
              @csrf @method('PATCH')
              <button type="submit" class="btn btn-secondary btn-sm"><i class="ti ti-door-exit"></i> Check out</button>
            </form>
          </div>
        </div>
      @empty
        <div class="empty-state is-compact"><p>Nobody is in right now.</p></div>
      @endforelse
    </div>
  </div>

  {{-- Everything else today --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-calendar"></i>
      <span class="card-title">Today</span>
    </div>
    <div class="card-body is-flush">
      @forelse($today as $visit)
        <div class="list-row is-center">
          <div class="list-row-main">
            <div class="list-row-title">{{ $visit->client->name }}</div>
            <div class="list-row-meta">
              {{ $visit->statusLabel() }}
              @if($visit->check_in_at) · in {{ $visit->check_in_at->format('h:i A') }}@endif
              @if($visit->check_out_at) · out {{ $visit->check_out_at->format('h:i A') }}@endif
              @if($visit->wasOverridden())
                <span class="badge badge-orange" title="{{ $visit->override_reason }}">
                  <i class="ti ti-alert-triangle"></i> admitted early
                </span>
              @endif
            </div>
          </div>
          <div class="list-row-actions">
            @unless($visit->client->trashed())
              <a href="{{ route('clients.show', $visit->client) }}" class="btn btn-secondary btn-sm">
                <i class="ti ti-eye"></i> <span class="btn-text">View</span>
              </a>
            @endunless
          </div>
        </div>
      @empty
        <div class="empty-state is-compact"><p>No visits logged today.</p></div>
      @endforelse
    </div>
  </div>

  </div>{{-- /.stack --}}

  {{-- Reject reason --}}
  <div id="rejectModal" class="modal">
    <div class="modal-backdrop" onclick="closeModal('rejectModal')"></div>
    <div class="modal-panel">
      <div class="modal-title">Decline visit</div>
      <div id="rejectWho" class="modal-sub"></div>
      <form method="POST" id="rejectForm">
        @csrf @method('PATCH')
        <label class="form-label">Reason <span class="form-hint">(optional, kept on record)</span></label>
        <textarea name="reason" class="form-control" placeholder="e.g. Not available today — ask them to book"></textarea>
        <div class="modal-actions">
          <button type="button" class="btn btn-secondary" onclick="closeModal('rejectModal')">Cancel</button>
          <button type="submit" class="btn btn-danger">Decline</button>
        </div>
      </form>
    </div>
  </div>

  <style>
    .at-reception{color:var(--warning);font-weight:600;}
    @media(max-width:640px){ .list-row-actions .btn{flex:1;justify-content:center;} }
  </style>

  <script>
    function openReject(action, name) {
      document.getElementById('rejectForm').action = action;
      document.getElementById('rejectWho').textContent = name;
      openModal('rejectModal');
    }
  </script>

@endsection
