@extends('layouts.app')

@section('title', 'All Guests')
@section('topbar-title', 'All Guests')
@section('topbar-sub', $clients->total() . ' guests')

@section('topbar-actions')
    @if(auth()->user()->isAdmin())
        <a href="{{ route('clients.export', request('filter','all')) }}" class="btn btn-secondary btn-sm">
            <i class="ti ti-file-spreadsheet"></i> Export
        </a>
    @endif
    <a href="{{ route('clients.create') }}" class="btn btn-primary btn-sm">
        <i class="ti ti-plus"></i> New Entry
    </a>
@endsection

@section('content')

    {{-- Filter bar --}}
    <div class="filter-bar">
        @foreach(['all'=>'All','today'=>'Today','week'=>'Week','month'=>'Month'] as $key=>$label)
            <a href="{{ route('clients.index', array_merge(request()->except('page'), ['filter'=>$key])) }}"
               class="filter-chip {{ request('filter','all') === $key ? 'active' : '' }}">{{ $label }}</a>
        @endforeach

        {{-- Keeps the active search / follow-up filter instead of dropping them --}}
        <input type="date" class="form-control filter-date"
               value="{{ request('date') }}"
               onchange="window.location='{{ route('clients.index', array_merge(request()->except(['page','filter','date']), ['filter'=>'date'])) }}&date='+this.value"/>

        <form method="GET" action="{{ route('clients.index') }}" class="search-wrap">
            <input type="hidden" name="filter" value="{{ request('filter','all') }}">
            @if(request('date'))
                <input type="hidden" name="date" value="{{ request('date') }}">
            @endif
            @if(request('followup'))
                <input type="hidden" name="followup" value="{{ request('followup') }}">
            @endif
            <i class="ti ti-search"></i>
            <input type="text" name="search" id="searchInput"
                   value="{{ request('search') }}"
                   placeholder="Search a name, phone number or date…" autocomplete="off"/>
            <script>
                let debounceTimer;
                document.getElementById('searchInput').addEventListener('input', function() {
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(() => { this.closest('form').submit(); }, 350);
                });
            </script>
        </form>
    </div>

    {{-- Follow-up status filter --}}
    <div class="filter-bar">
        <span class="filter-bar-label">Follow-up:</span>
        @foreach(['overdue'=>'Overdue','today'=>'Due Today','week'=>'Next 7 Days','completed'=>'Completed'] as $key=>$label)
            <a href="{{ route('clients.index', array_merge(request()->except(['page','followup']), ['followup'=>$key])) }}"
               class="filter-chip {{ request('followup') === $key ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
        @if(request('followup'))
            <a href="{{ route('clients.index', request()->except(['page','followup'])) }}" class="filter-chip">
                <i class="ti ti-x"></i> Clear
            </a>
        @endif
    </div>

    <div class="records-summary">
        Showing {{ $clients->firstItem() }}–{{ $clients->lastItem() }} of {{ $clients->total() }} guests
    </div>

    {{-- ── DESKTOP TABLE ─────────────────────────────────────────── --}}
    <div class="card desktop-table">
        <div class="table-scroll">
            <table class="data-table">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Client / Company</th>
                    <th>Phone</th>
                    <th>Age</th>
                    <th>Gender</th>
                    <th>Guest Type</th>
                    <th>Referred By</th>
                    <th>Last Visit</th>
                    <th>Added By</th>
                    <th class="th-actions">Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse($clients as $i => $c)
                    <tr class="is-clickable" onclick="window.location='{{ route('clients.show', $c) }}'">
                        <td class="col-mono">{{ $clients->firstItem() + $i }}</td>
                        <td>
                            <div class="col-name">
                                {{ $c->name }}
                                @if($c->isFlagged())
                                    <span class="badge badge-solid-red" title="{{ $c->blacklist_reason }}">
                                        <i class="ti ti-alert-triangle"></i>
                                        {{ $c->isFlagConfirmed() ? 'Watchlist' : 'Flagged' }}
                                    </span>
                                @endif
                                {{-- Repeat guests at a glance. The intake is itself a
                                     visit row, so this is the true arrival count. --}}
                                @if($c->visits_count > 1)
                                    <span class="badge badge-green" title="{{ $c->visits_count }} visits on record">
                                        <i class="ti ti-repeat"></i> {{ $c->visits_count }}×
                                    </span>
                                @endif
                            </div>
                            @if($c->contact)
                                <div class="list-row-meta">{{ $c->contact }}</div>
                            @endif
                        </td>
                        <td class="col-mono">{{ $c->phone ?: '—' }}</td>
                        <td>{{ $c->age ?: '—' }}</td>
                        <td>
                            @if($c->gender === 'Female') <span class="badge badge-pink">Female</span>
                            @elseif($c->gender === 'Male') <span class="badge badge-blue">Male</span>
                            @elseif($c->gender) <span class="badge badge-gray">{{ $c->gender }}</span>
                            @else —
                            @endif
                        </td>
                        <td>{{ $c->industry ?: '—' }}</td>
                        <td class="col-sm">{{ $c->referral ?: '—' }}</td>
                        <td class="col-mono">
                            @php($last = $c->visits_max_visit_date)
                            @if($last)
                                {{ \Carbon\Carbon::parse($last)->format('d M Y') }}
                                @if(\Carbon\Carbon::parse($last)->isToday())
                                    <div class="today-flag">Today</div>
                                @endif
                            @else
                                {{ $c->intake_at->format('d M Y') }}
                            @endif
                        </td>
                        <td class="col-sm">{{ $c->createdBy?->name ?? '—' }}</td>
                        <td class="col-actions" onclick="event.stopPropagation();">
                            <div class="action-group">
                                <a href="{{ route('clients.show', $c) }}" class="btn btn-secondary btn-sm btn-icon" title="View">
                                    <i class="ti ti-eye"></i>
                                </a>
                                <a href="{{ route('clients.edit', $c) }}" class="btn btn-secondary btn-sm btn-icon" title="Edit">
                                    <i class="ti ti-pencil"></i>
                                </a>
                                @if(auth()->user()->isAdmin())
                                    <button type="button" class="btn btn-danger btn-sm btn-icon"
                                            onclick="confirmDelete('{{ route('clients.destroy', $c) }}', '{{ addslashes($c->name) }}')">
                                        <i class="ti ti-trash"></i>
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10">
                            <div class="empty-state">
                                <i class="ti ti-users"></i>
                                <h3>No guests found</h3>
                                <p>Try a different filter or <a href="{{ route('clients.create') }}">add a guest</a>.</p>
                            </div>
                        </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if($clients->hasPages())
            <div class="pagination-bar">{{ $clients->links() }}</div>
        @endif
    </div>

    {{-- ── MOBILE CARDS ──────────────────────────────────────────── --}}
    <div class="mobile-cards">
        @forelse($clients as $i => $c)
            <div class="mobile-card" onclick="window.location='{{ route('clients.show', $c) }}'">
                <div class="mc-header">
                    <div class="mc-avatar">{{ strtoupper(substr($c->name, 0, 1)) }}</div>
                    <div class="mc-info">
                        <div class="mc-name">{{ $c->name }}</div>
                        @if($c->contact)
                            <div class="mc-sub">{{ $c->contact }}</div>
                        @endif
                        <div class="mc-badges">
                            @if($c->visits_count > 1)
                                <span class="badge badge-green"><i class="ti ti-repeat"></i> {{ $c->visits_count }} visits</span>
                            @endif
                            @if($c->gender === 'Female') <span class="badge badge-pink">Female</span>
                            @elseif($c->gender === 'Male') <span class="badge badge-blue">Male</span>
                            @elseif($c->gender) <span class="badge badge-gray">{{ $c->gender }}</span>
                            @endif
                            @if($c->age) <span class="badge badge-gray">Age {{ $c->age }}</span> @endif
                            @if($c->industry) <span class="badge badge-green">{{ $c->industry }}</span> @endif
                        </div>
                    </div>
                    <div class="mc-date">
                        @php($last = $c->visits_max_visit_date)
                        {{ $last ? \Carbon\Carbon::parse($last)->format('d M Y') : $c->intake_at->format('d M Y') }}
                        @if($last && \Carbon\Carbon::parse($last)->isToday())
                            <div class="today-flag">Today</div>
                        @endif
                    </div>
                </div>

                <div class="mc-body">
                    @if($c->phone)
                        <div class="mc-row"><i class="ti ti-phone"></i><span>{{ $c->phone }}</span></div>
                    @endif
                    @if($c->referral)
                        <div class="mc-row"><i class="ti ti-share"></i><span>Referred by {{ $c->referral }}</span></div>
                    @endif
                    @if($c->createdBy)
                        <div class="mc-row"><i class="ti ti-user-check"></i><span>Added by {{ $c->createdBy->name }}</span></div>
                    @endif
                </div>

                <div class="mc-actions" onclick="event.stopPropagation();">
                    <a href="{{ route('clients.show', $c) }}" class="btn btn-secondary btn-sm">
                        <i class="ti ti-eye"></i> View
                    </a>
                    <a href="{{ route('clients.edit', $c) }}" class="btn btn-secondary btn-sm">
                        <i class="ti ti-pencil"></i> Edit
                    </a>
                    @if(auth()->user()->isAdmin())
                        <button type="button" class="btn btn-danger btn-sm"
                                onclick="confirmDelete('{{ route('clients.destroy', $c) }}', '{{ addslashes($c->name) }}')">
                            <i class="ti ti-trash"></i> Delete
                        </button>
                    @endif
                </div>
            </div>
        @empty
            <div class="empty-state card">
                <i class="ti ti-users"></i>
                <h3>No guests found</h3>
                <p>Try a different filter or <a href="{{ route('clients.create') }}">add a guest</a>.</p>
            </div>
        @endforelse

        @if($clients->hasPages())
            <div class="mobile-pag">
                @if(!$clients->onFirstPage())
                    <a href="{{ $clients->previousPageUrl() }}" class="btn btn-secondary btn-sm">
                        <i class="ti ti-chevron-left"></i> Prev
                    </a>
                @else
                    <span></span>
                @endif
                <span class="mobile-pag-info">Page {{ $clients->currentPage() }} of {{ $clients->lastPage() }}</span>
                @if($clients->hasMorePages())
                    <a href="{{ $clients->nextPageUrl() }}" class="btn btn-secondary btn-sm">
                        Next <i class="ti ti-chevron-right"></i>
                    </a>
                @else
                    <span></span>
                @endif
            </div>
        @endif
    </div>

    <style>
        .records-summary{font-size:var(--fs-sm);color:var(--ink-3);margin-bottom:var(--s-3);}
        .today-flag{font-size:var(--fs-2xs);color:var(--success);font-weight:700;}

        /* Desktop shows the table; phones get the card list below. */
        .desktop-table{display:block;}
        .mobile-cards{display:none;}

        .mobile-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);margin-bottom:var(--s-2);overflow:hidden;cursor:pointer;transition:box-shadow var(--t),transform var(--t);box-shadow:var(--shadow-sm);}
        .mobile-card:active{transform:scale(.99);}
        .mc-header{display:flex;align-items:flex-start;gap:var(--s-3);padding:var(--s-3) var(--s-3) var(--s-2);}
        .mc-avatar{width:40px;height:40px;border-radius:50%;background:var(--brand-light);color:var(--brand);font-size:var(--fs-xl);font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
        .mc-info{flex:1;min-width:0;}
        .mc-name{font-size:var(--fs-md);font-weight:700;color:var(--ink);margin-bottom:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
        .mc-sub{font-size:var(--fs-sm);color:var(--ink-3);margin-bottom:var(--s-1);}
        .mc-badges{display:flex;flex-wrap:wrap;gap:var(--s-1);}
        .mc-date{font-size:var(--fs-xs);color:var(--ink-3);white-space:nowrap;flex-shrink:0;text-align:right;padding-top:2px;}
        .mc-body{padding:0 var(--s-3) var(--s-2);display:flex;flex-direction:column;gap:var(--s-1);}
        .mc-row{display:flex;align-items:center;gap:var(--s-2);font-size:var(--fs-sm);color:var(--ink-2);}
        .mc-row .ti{font-size:var(--ic-sm);color:var(--ink-4);flex-shrink:0;}
        .mc-actions{display:flex;align-items:center;gap:var(--s-2);padding:var(--s-2) var(--s-3);border-top:1px solid var(--border-light);background:var(--surface-2);}
        .mobile-pag{display:flex;align-items:center;justify-content:space-between;padding:var(--s-4) 0;gap:var(--s-2);}
        .mobile-pag-info{font-size:var(--fs-md);color:var(--ink-3);}

        @media(max-width:768px){
            .desktop-table{display:none;}
            .mobile-cards{display:block;}
            .search-wrap{max-width:100%;min-width:0;width:100%;margin-left:0;}
        }
    </style>

@endsection
