@extends('layouts.app')

@section('title', 'Dashboard')

@section('topbar-title', 'Dashboard')
@section('topbar-sub', now()->format('l, d M Y'))

@section('topbar-actions')
    @if(auth()->user()->isAdmin())
        <a href="{{ route('clients.export') }}" class="btn btn-secondary btn-sm">
            <i class="ti ti-file-spreadsheet"></i> Export Excel
        </a>
    @endif
  <a href="{{ route('clients.create') }}" class="btn btn-primary btn-sm">
    <i class="ti ti-plus"></i> New Entry
  </a>
@endsection

@section('content')

<div class="stack">

{{-- Stat Cards --}}
<div class="stat-grid">
  <div class="stat-card">
    <div class="stat-icon is-brand"><i class="ti ti-users"></i></div>
    <div class="stat-value">{{ $total }}</div>
    <div class="stat-label">Total Guests</div>
    <div class="stat-delta"><i class="ti ti-database"></i> All time</div>
  </div>
  <a href="{{ route('visits.index') }}" class="stat-card">
    <div class="stat-icon is-success"><i class="ti ti-calendar-today"></i></div>
    <div class="stat-value">{{ $today }}</div>
    <div class="stat-label">Arrivals Today</div>
    <div class="stat-delta"><i class="ti ti-clock"></i> {{ now()->format('d M') }}</div>
  </a>
  <a href="{{ route('visits.index') }}" class="stat-card">
    <div class="stat-icon is-success"><i class="ti ti-door-enter"></i></div>
    <div class="stat-value">{{ $inBuilding }}</div>
    <div class="stat-label">In the Building</div>
    <div class="stat-delta"><i class="ti ti-users"></i> Right now</div>
  </a>
  <div class="stat-card">
    <div class="stat-icon is-warning"><i class="ti ti-calendar-month"></i></div>
    <div class="stat-value">{{ $month }}</div>
    <div class="stat-label">This Month</div>
    <div class="stat-delta"><i class="ti ti-trending-up"></i> {{ now()->format('F') }}</div>
  </div>
  <div class="stat-card">
    <div class="stat-icon is-pink"><i class="ti ti-venus-mars"></i></div>
    <div class="stat-value">{{ $genders->get('Female', 0) }}</div>
    <div class="stat-label">Female Guests</div>
    <div class="stat-delta"><i class="ti ti-user"></i> {{ $genders->get('Male', 0) }} male</div>
  </div>
  <div class="stat-card">
    <div class="stat-icon"><i class="ti ti-chart-bar"></i></div>
    <div class="stat-value">{{ $avgAge ? round($avgAge) : '—' }}</div>
    <div class="stat-label">Avg. Age</div>
    <div class="stat-delta"><i class="ti ti-user-check"></i> Years</div>
  </div>
</div>

{{-- Charts Row --}}
<div class="chart-grid">

  {{-- Gender --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-venus-mars"></i>
      <span class="card-title">By Gender</span>
    </div>
    <div class="card-body">
      <div class="mini-chart">
        @php $gTotal = $genders->sum() ?: 1; @endphp
        @foreach([['Male','fill-blue'],['Female','fill-pink'],['Other','fill-gray']] as [$g,$cls])
          @php $cnt = $genders->get($g, 0); $pct = round($cnt/$gTotal*100); @endphp
          <div class="chart-row">
            <div class="chart-lbl">{{ $g }}</div>
            <div class="chart-track">
              <div class="chart-fill {{ $cls }}" style="width:{{ $pct }}%">{{ $cnt > 0 ? $cnt : '' }}</div>
            </div>
          </div>
        @endforeach
      </div>
    </div>
  </div>

  {{-- Industries --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-building"></i>
      <span class="card-title">Guest Type</span>
    </div>
    <div class="card-body">
      <div class="mini-chart">
        @php
          $indMax = $industries->max('cnt') ?: 1;
          $fills = ['fill-blue','fill-teal','fill-orange','fill-pink','fill-gray'];
        @endphp
        @foreach($industries as $i => $ind)
          <div class="chart-row">
            <div class="chart-lbl">{{ $ind->industry ?: 'Unknown' }}</div>
            <div class="chart-track">
              <div class="chart-fill {{ $fills[$i % 5] }}" style="width:{{ round($ind->cnt/$indMax*100) }}%">{{ $ind->cnt }}</div>
            </div>
          </div>
        @endforeach
        @if($industries->isEmpty())
          <p class="chart-empty">No data yet</p>
        @endif
      </div>
    </div>
  </div>

  {{-- This week daily --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-calendar-week"></i>
      <span class="card-title">Arrivals This Week</span>
    </div>
    <div class="card-body">
      <div class="mini-chart">
        @php
          // Arrivals per day, not registrations — a returning guest counts
          // every time they come, same as the Today tile above.
          //
          // Runs Saturday→Friday, the office week, so this agrees with the
          // Week filter on All Guests. It used to be a rolling last-7-days,
          // which started on a different weekday every day.
          $weekStart = now()->startOfWeek(\Carbon\CarbonInterface::SATURDAY);
          $days = collect();
          for($d=0;$d<7;$d++){
            $date = (clone $weekStart)->addDays($d);
            $days->push([
              'label' => $date->format('D'),
              'count' => \App\Models\Visit::whereDate('visit_date',$date)->count(),
              'ahead' => $date->isFuture() && ! $date->isToday(),
            ]);
          }
          $wMax = $days->max('count') ?: 1;
        @endphp
        @foreach($days as $day)
          <div class="chart-row {{ $day['ahead'] ? 'is-ahead' : '' }}">
            <div class="chart-lbl">{{ $day['label'] }}</div>
            <div class="chart-track">
              <div class="chart-fill fill-teal" style="width:{{ round($day['count']/$wMax*100) }}%">{{ $day['count'] > 0 ? $day['count'] : '' }}</div>
            </div>
          </div>
        @endforeach
      </div>
    </div>
  </div>

  {{-- Quick links --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-bolt"></i>
      <span class="card-title">Quick Actions</span>
    </div>
    <div class="card-body quick-actions">
      <a href="{{ route('clients.create') }}" class="btn btn-primary btn-sm">
        <i class="ti ti-user-plus"></i> New Entry
      </a>
      <a href="{{ route('clients.index', ['filter'=>'today']) }}" class="btn btn-secondary btn-sm">
        <i class="ti ti-calendar-today"></i> Today's Guests
      </a>
        @if(auth()->user()->isAdmin())
            <a href="{{ route('clients.export') }}" class="btn btn-secondary btn-sm">
                <i class="ti ti-file-spreadsheet"></i> Export Excel
            </a>
            <a href="{{ route('clients.export', 'month') }}" class="btn btn-secondary btn-sm">
                <i class="ti ti-file-download"></i> Export This Month
            </a>
        @endif
    </div>
  </div>

</div>

{{-- Follow-ups Due --}}
@if($followups->count())
    <div class="card">
        <div class="card-header">
            <i class="ti ti-calendar-due"></i>
            <span class="card-title">Follow-ups Due <span class="card-sub">(next 7 days)</span></span>
            @if($followupsOverdueCount)
                <span class="badge badge-red">{{ $followupsOverdueCount }} overdue</span>
            @endif
            <span class="badge badge-gray">{{ $followupsWeekCount }} total</span>
            <a href="{{ route('clients.index', ['followup' => 'week']) }}" class="btn btn-secondary btn-sm">View all</a>
        </div>
        <div class="table-scroll">
            <table class="data-table">
                <thead>
                <tr>
                    <th>Client</th><th>Visiting</th><th>Organization</th><th>Follow-up Date</th><th>Next Step</th><th class="th-actions">Actions</th>
                </tr>
                </thead>
                <tbody>
                @foreach($followups as $f)
                    @php $overdue = $f->followup_date->isPast(); @endphp
                    <tr>
                        <td class="col-name">{{ $f->name }}</td>
                        <td class="col-sm">{{ $f->visiting_person ?: '—' }}</td>
                        <td class="col-sm">{{ $f->organization ?: '—' }}</td>
                        <td>
              <span class="badge {{ $overdue ? 'badge-red' : 'badge-orange' }}">
                {{ $f->followup_date->format('d M Y') }}
                  @if($overdue) · Overdue @endif
              </span>
                        </td>
                        <td class="col-muted">{{ Str::limit($f->next_step, 50) ?: '—' }}</td>
                        <td class="col-actions">
                            <div class="action-group">
                                <a href="{{ route('clients.show', $f) }}" class="btn btn-secondary btn-sm btn-icon" title="View">
                                    <i class="ti ti-eye"></i>
                                </a>
                                <form method="POST" action="{{ route('clients.followup.complete', $f) }}">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn btn-success btn-sm btn-icon" title="Mark Complete">
                                        <i class="ti ti-check"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif


{{-- Recent Entries --}}
<div class="card">
  <div class="card-header">
    <i class="ti ti-clock"></i>
    <span class="card-title">Recent Entries</span>
    <a href="{{ route('clients.index') }}" class="btn btn-secondary btn-sm">
      View all <i class="ti ti-arrow-right"></i>
    </a>
  </div>
  <div class="table-scroll">
    <table class="data-table">
      <thead>
        <tr>
          <th>Client</th><th>Phone</th><th>Age</th><th>Gender</th><th>Guest Type</th><th>Date</th><th class="th-actions"></th>
        </tr>
      </thead>
      <tbody>
        @forelse($recent as $c)
          <tr>
            <td class="col-name">{{ $c->name }}</td>
            <td class="col-mono">{{ $c->phone ?: '—' }}</td>
            <td>{{ $c->age ?: '—' }}</td>
            <td>
              @if($c->gender === 'Female')
                <span class="badge badge-pink">Female</span>
              @elseif($c->gender === 'Male')
                <span class="badge badge-blue">Male</span>
              @elseif($c->gender)
                <span class="badge badge-gray">{{ $c->gender }}</span>
              @else
                —
              @endif
            </td>
            <td>{{ $c->industry ?: '—' }}</td>
            <td class="col-mono">{{ $c->intake_at->format('d M Y, h:i A') }}</td>
            <td class="col-actions">
              <a href="{{ route('clients.show', $c) }}" class="btn btn-secondary btn-sm btn-icon">
                <i class="ti ti-eye"></i>
              </a>
            </td>
          </tr>
        @empty
          <tr><td colspan="7">
            <div class="empty-state">
              <i class="ti ti-users"></i>
              <h3>No entries yet</h3>
              <p>Add your first client record.</p>
            </div>
          </td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>

</div>{{-- /.stack --}}

<style>
  .quick-actions{display:flex;flex-direction:column;gap:var(--s-2);}
  .quick-actions .btn{justify-content:center;}
  /* Days later in the office week that haven't happened yet. */
  .chart-row.is-ahead{opacity:.45;}
</style>

@endsection
