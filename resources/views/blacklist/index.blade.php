@extends('layouts.app')

@section('title', 'Watchlist')
@section('topbar-title', 'Watchlist')
@section('topbar-sub', $pendingCount . ' awaiting confirmation')

@section('content')

  <div class="note">
    <i class="ti ti-shield-check"></i>
    <span>
      Reception is warned automatically — when a flagged guest's number or name comes up on the
      New Entry form or in the guest list, the warning appears on its own. Nobody has to remember to check here.
    </span>
  </div>

  <div class="filter-bar">
    @foreach([
      'all'       => 'All (' . ($pendingCount + $confirmedCount) . ')',
      'pending'   => 'Awaiting confirmation (' . $pendingCount . ')',
      'confirmed' => 'Confirmed (' . $confirmedCount . ')',
    ] as $key => $label)
      <a href="{{ route('blacklist.index', ['status' => $key]) }}"
         class="filter-chip {{ $status === $key ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
  </div>

  <div class="card">
    <div class="card-body is-flush">
      @forelse($clients as $c)
        <div class="list-row {{ $c->isFlagConfirmed() ? '' : 'is-pending' }}">
          <div class="list-row-av {{ $c->isFlagConfirmed() ? 'is-danger' : 'is-warning' }}">
            <i class="ti ti-{{ $c->isFlagConfirmed() ? 'alert-triangle' : 'clock' }}"></i>
          </div>

          <div class="list-row-main">
            <div class="list-row-title">
              <a href="{{ route('clients.show', $c) }}">{{ $c->name }}</a>
              @if($c->phone)
                <span class="mono wl-phone">{{ $c->phone }}</span>
              @endif
              @unless($c->isFlagConfirmed())
                <span class="badge badge-orange">Awaiting confirmation</span>
              @endunless
            </div>
            @if($c->blacklist_reason)
              <div class="list-row-body">{{ $c->blacklist_reason }}</div>
            @endif
            <div class="list-row-meta is-faint">
              Raised by {{ $c->blacklistedBy?->name ?? 'unknown' }}
              {{ $c->blacklisted_at?->format('d M Y, h:i A') }}
              @if($c->isFlagConfirmed() && $c->blacklistConfirmedBy)
                · confirmed by {{ $c->blacklistConfirmedBy->name }}
              @endif
              · {{ $c->visits_count }} visit{{ $c->visits_count === 1 ? '' : 's' }} on record
            </div>
          </div>

          <div class="list-row-actions">
            @unless($c->isFlagConfirmed())
              <form method="POST" action="{{ route('blacklist.confirm', $c) }}">
                @csrf @method('PATCH')
                <button type="submit" class="btn btn-danger btn-sm">Confirm</button>
              </form>
            @endunless
            <form method="POST" action="{{ route('blacklist.clear', $c) }}"
                  onsubmit="return confirm('Remove {{ addslashes($c->name) }} from the watchlist?');">
              @csrf @method('PATCH')
              <button type="submit" class="btn btn-secondary btn-sm">Remove</button>
            </form>
          </div>
        </div>
      @empty
        <div class="empty-state">
          <i class="ti ti-shield-check is-success"></i>
          <h3>Nobody on the watchlist</h3>
          <p>Flag someone from their record when something happens at the desk.</p>
        </div>
      @endforelse
    </div>

    @if($clients->hasPages())
      <div class="pagination-bar">{{ $clients->links() }}</div>
    @endif
  </div>

  <style>
    .wl-phone{font-size:var(--fs-sm);color:var(--ink-3);font-weight:400;}
    @media(max-width:600px){ .list-row-actions .btn{flex:1;justify-content:center;} }
  </style>

@endsection
