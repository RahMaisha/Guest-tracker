@extends('layouts.app')

@section('title', 'Regulars')
@section('topbar-title', 'Regulars')
@section('topbar-sub', $clients->total() . ' people')

@section('content')

  <div class="note">
    <i class="ti ti-repeat"></i>
    <span>
      Anyone tagged by staff, or who has visited <strong>{{ $threshold }}+ times in the last {{ $days }} days</strong>.
      Tap <strong>Arriving now</strong> to log a visit without retyping anything.
    </span>
  </div>

  <div class="filter-bar">
    @foreach(['all'=>'All','frequent'=>'By visit count','tagged'=>'Tagged by staff'] as $key => $label)
      <a href="{{ route('regulars.index', ['type'=>$key]) }}"
         class="filter-chip {{ $filter === $key ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
  </div>

  <div class="card">
    <div class="card-body is-flush">
      @forelse($clients as $c)
        <div class="list-row is-center is-hoverable">
          <div class="list-row-av">{{ strtoupper(substr($c->name, 0, 1)) }}</div>

          <div class="list-row-main">
            <div class="list-row-title">
              <a href="{{ route('clients.show', $c) }}">{{ $c->name }}</a>
              @if($c->is_regular)
                <span class="badge badge-blue"><i class="ti ti-star"></i> Tagged</span>
              @endif
              @if($c->isFlagged())
                <span class="badge badge-solid-red">
                  <i class="ti ti-alert-triangle"></i> Watchlist
                </span>
              @endif
            </div>
            <div class="list-row-meta">
              <strong>{{ $c->recent_visits_count }}</strong> visit{{ $c->recent_visits_count === 1 ? '' : 's' }}
              in {{ $days }} days · {{ $c->visits_count }} total
              @if($c->visits_max_visit_date)
                · last {{ \Carbon\Carbon::parse($c->visits_max_visit_date)->format('d M Y') }}
              @endif
            </div>
            @if($c->contact || $c->host)
              <div class="list-row-meta">
                @if($c->contact){{ $c->contact }}@endif
                @if($c->host) · usually sees {{ $c->host->name }}@endif
              </div>
            @endif
          </div>

          <div class="list-row-actions">
            @if($todaysVisit = $todaysVisits->get($c->id))
              <span class="badge badge-green"><i class="ti ti-check"></i> Here today</span>
              {{-- Undoes exactly this tap — e.g. the wrong person was picked
                   by mistake. Anything not dated today stays admin-only; see
                   ClientController::destroyVisit(). --}}
              <form method="POST" action="{{ route('clients.visits.destroy', [$c, $todaysVisit->id]) }}"
                    onsubmit="return confirm('Undo today\'s arrival for {{ addslashes($c->name) }}? This cannot be undone.');">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-secondary btn-sm" title="Wrong person? Undo this arrival">
                  <i class="ti ti-arrow-back-up"></i> Undo
                </button>
              </form>
            @else
              {{-- The whole point of this screen: one tap, no retyping.
                   A flagged guest still gets logged, but not silently. --}}
              <form method="POST" action="{{ route('visits.store', $c) }}">
                @csrf
                <input type="hidden" name="host_id" value="{{ $c->host_id }}">
                <input type="hidden" name="visiting_person" value="{{ $c->visiting_person }}">
                <input type="hidden" name="organization" value="{{ $c->organization }}">
                <button type="submit" class="btn btn-primary btn-sm"
                  @if($c->isFlagged())
                    onclick="return confirm('This guest is on the watchlist.\n\n{{ addslashes($c->blacklist_reason ?: 'No reason recorded.') }}\n\nLog their arrival anyway?');"
                  @endif>
                  <i class="ti ti-door-enter"></i> Arriving now
                </button>
              </form>
            @endif

            @if($c->is_regular)
              <form method="POST" action="{{ route('regulars.untag', $c) }}">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-secondary btn-sm btn-icon" title="Remove tag">
                  <i class="ti ti-star-off"></i>
                </button>
              </form>
            @endif
          </div>
        </div>
      @empty
        <div class="empty-state">
          <i class="ti ti-repeat"></i>
          <h3>No regulars yet</h3>
          <p>
            People appear here automatically once they've visited {{ $threshold }} times in {{ $days }} days,
            or you can tag someone from their record.
          </p>
        </div>
      @endforelse
    </div>

    @if($clients->hasPages())
      <div class="pagination-bar">{{ $clients->links() }}</div>
    @endif
  </div>

@endsection
