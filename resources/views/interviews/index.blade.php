@extends('layouts.app')

@section('title', 'Interviews')
@section('topbar-title', 'Interviews')
@section('topbar-sub', $stats['month'] . ' this month')

@section('topbar-actions')
  <a href="{{ route('interviews.create') }}" class="btn btn-primary btn-sm">
    <i class="ti ti-user-plus"></i> <span class="btn-text">Log Candidate</span>
  </a>
@endsection

@section('content')

  <div class="stack">

  {{-- Short dashboard: how many candidates, over what period, for how many roles. --}}
  <div class="stat-grid">
    <div class="stat-card">
      <div class="stat-icon is-brand"><i class="ti ti-user-search"></i></div>
      <div class="stat-value">{{ $stats['today'] }}</div>
      <div class="stat-label">Candidates today</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon is-success"><i class="ti ti-calendar-week"></i></div>
      <div class="stat-value">{{ $stats['week'] }}</div>
      <div class="stat-label">This week</div>
      <div class="stat-delta"><i class="ti ti-clock"></i> Sat–Fri</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon is-warning"><i class="ti ti-calendar-month"></i></div>
      <div class="stat-value">{{ $stats['month'] }}</div>
      <div class="stat-label">This month</div>
      <div class="stat-delta"><i class="ti ti-trending-up"></i> {{ now()->format('F') }}</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon"><i class="ti ti-briefcase"></i></div>
      <div class="stat-value">{{ $stats['roles'] }}</div>
      <div class="stat-label">Roles this month</div>
    </div>
  </div>

  {{-- Candidates per role — the headline recruitment figure. --}}
  @if($roles->count())
    <div class="card">
      <div class="card-header">
        <i class="ti ti-briefcase"></i>
        <span class="card-title">
          Candidates by role
          @if($company !== '')<span class="card-sub">· {{ $company }}</span>@endif
        </span>
        @if($role !== '')
          <a href="{{ route('interviews.index', ['period' => $filter, 'company' => $company]) }}" class="btn btn-secondary btn-sm">
            <i class="ti ti-x"></i> Clear role
          </a>
        @endif
      </div>
      <div class="card-body is-flush">
        @foreach($roles as $r)
          <a href="{{ route('interviews.index', ['period' => 'all', 'role' => $r->interview_role, 'company' => $company]) }}"
             class="list-row is-center is-hoverable role-row {{ $role === $r->interview_role ? 'is-selected' : '' }}">
            <div class="list-row-main">
              <div class="list-row-title">{{ $r->interview_role }}</div>
              <div class="list-row-meta">
                last {{ \Carbon\Carbon::parse($r->last_seen)->format('d M Y') }}
              </div>
            </div>
            <div class="list-row-actions">
              <span class="badge badge-blue">
                {{ $r->candidates }} candidate{{ $r->candidates === 1 ? '' : 's' }}
              </span>
            </div>
          </a>
        @endforeach
      </div>
    </div>
  @endif

  {{-- The list --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-list-search"></i>
      <span class="card-title">
        Interview log
        @if($role !== '')<span class="card-sub">· {{ $role }}</span>@endif
        @if($company !== '')<span class="card-sub">· {{ $company }}</span>@endif
      </span>
      @if($role !== '' || $company !== '')
        <a href="{{ route('interviews.index', ['period' => $filter, 'search' => $search]) }}" class="btn btn-secondary btn-sm">
          <i class="ti ti-x"></i> Clear filter
        </a>
      @endif
    </div>

    <div class="card-body">
      <div class="filter-bar">
        @foreach(['today'=>'Today','week'=>'This week','month'=>'This month','all'=>'All time'] as $key => $label)
          <a href="{{ route('interviews.index', ['period'=>$key, 'role'=>$role, 'company'=>$company, 'search'=>$search]) }}"
             class="filter-chip {{ $filter === $key ? 'active' : '' }}">{{ $label }}</a>
        @endforeach

        <form method="GET" action="{{ route('interviews.index') }}" class="search-wrap">
          <input type="hidden" name="period" value="{{ $filter }}">
          @if($role !== '')<input type="hidden" name="role" value="{{ $role }}">@endif
          @if($company !== '')<input type="hidden" name="company" value="{{ $company }}">@endif
          <i class="ti ti-search"></i>
          <input type="text" name="search" value="{{ $search }}"
                 placeholder="Search a name, phone, role or company…" autocomplete="off"/>
        </form>
      </div>
    </div>

    <div class="table-scroll">
      <table class="data-table">
        <thead>
          <tr>
            <th>Candidate</th>
            <th>Role</th>
            <th>Company</th>
            <th>Date</th>
            <th>Interviewer</th>
            <th>In</th>
            <th>Out</th>
            <th class="th-actions">Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse($visits as $visit)
            <tr>
              <td>
                <div class="col-name">{{ $visit->client->name }}</div>
                @if($visit->client->phone)
                  <div class="list-row-meta mono">{{ $visit->client->phone }}</div>
                @endif
              </td>
              <td>
                @if($visit->interview_role)
                  <a href="{{ route('interviews.index', ['period'=>'all', 'role'=>$visit->interview_role]) }}"
                     class="badge badge-orange" title="Filter to this role">{{ $visit->interview_role }}</a>
                @else
                  <span class="col-blank">— not recorded</span>
                @endif
              </td>
              <td class="col-sm">
                @if($visit->organization)
                  <a href="{{ route('interviews.index', ['period'=>'all', 'company'=>$visit->organization]) }}"
                     title="Filter to this company">{{ $visit->organization }}</a>
                @else
                  <span class="col-blank">—</span>
                @endif
              </td>
              <td class="col-mono">{{ $visit->visit_date->format('d M Y') }}</td>
              <td class="col-sm">{{ $visit->hostLabel() }}</td>
              <td class="col-mono">{{ $visit->check_in_at?->format('h:i A') ?: '—' }}</td>
              <td class="col-mono">{{ $visit->check_out_at?->format('h:i A') ?: '—' }}</td>
              <td class="col-actions">
                <div class="action-group">
                  @unless($visit->client->trashed())
                    <a href="{{ route('clients.show', $visit->client) }}"
                       class="btn btn-secondary btn-sm btn-icon" title="Open record">
                      <i class="ti ti-eye"></i>
                    </a>
                  @endunless
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="8">
              <div class="empty-state">
                <i class="ti ti-user-search"></i>
                <h3>No interviews logged{{ $filter === 'today' ? ' today' : '' }}</h3>
                <p>Log a candidate when they arrive at the desk.</p>
                <p class="empty-cta">
                  <a href="{{ route('interviews.create') }}" class="btn btn-primary">
                    <i class="ti ti-user-plus"></i> Log Candidate
                  </a>
                </p>
                @if($filter !== 'all')
                  <p class="empty-alt">
                    Or <a href="{{ route('interviews.index', ['period' => 'all']) }}">look at all time</a>.
                  </p>
                @endif
              </div>
            </td></tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if($visits->hasPages())
      <div class="pagination-bar">{{ $visits->links() }}</div>
    @endif
  </div>

  </div>{{-- /.stack --}}

  <div class="note note-footer">
    <i class="ti ti-info-circle"></i>
    <span>
      Candidates are checked in and badged at the desk exactly like any other
      guest, so they still appear on Attendance and in the building count, and
      stay searchable in All Guests. They are kept out of the dashboard's guest
      count and out of the regulars rule. Tap a role or company below to filter
      the log to it.
    </span>
  </div>

  <style>
    .empty-cta{margin-top:var(--s-4);}
    .empty-alt{margin-top:var(--s-3);font-size:var(--fs-sm);}
    .role-row{text-decoration:none;}
    .role-row.is-selected{background:var(--brand-pale);}
    .col-blank{font-size:var(--fs-xs);color:var(--ink-4);}
  </style>

@endsection
