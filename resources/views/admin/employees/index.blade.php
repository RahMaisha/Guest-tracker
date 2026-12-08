@extends('layouts.app')

@section('title', 'Staff List')
@section('topbar-title', 'Staff List')
@section('topbar-sub', $employees->total() . ' people')

@section('topbar-actions')
  <a href="{{ route('admin.employees.create') }}" class="btn btn-primary btn-sm">
    <i class="ti ti-user-plus"></i> <span class="btn-text">Add Staff</span>
  </a>
@endsection

@section('content')

  <div class="filter-bar">
    @foreach(['active'=>'Active','stakeholder'=>'Stakeholders','inactive'=>'Inactive','all'=>'All'] as $key=>$label)
      <a href="{{ route('admin.employees.index', ['status'=>$key]) }}"
         class="filter-chip {{ request('status','active') === $key ? 'active' : '' }}">{{ $label }}</a>
    @endforeach

    <form method="GET" action="{{ route('admin.employees.index') }}" class="search-wrap">
      <input type="hidden" name="status" value="{{ request('status','active') }}">
      <i class="ti ti-search"></i>
      <input type="text" name="search" value="{{ request('search') }}" placeholder="Search name or designation…"/>
    </form>
  </div>

  <div class="card">
    <div class="table-scroll">
      <table class="data-table">
        <thead>
          <tr>
            <th>Name</th>
            <th>Designation</th>
            <th>Department</th>
            <th>Receives Requests</th>
            <th>Status</th>
            <th class="th-actions">Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse($employees as $e)
            <tr>
              <td>
                <div class="cell-person">
                  <div class="avatar-sm {{ $e->is_stakeholder ? 'is-brand' : '' }}">
                    {{ strtoupper(substr($e->name,0,1)) }}
                  </div>
                  <div class="col-name">{{ $e->name }}</div>
                </div>
              </td>
              <td class="col-sm">{{ $e->designation ?: '—' }}</td>
              <td class="col-muted">{{ $e->department ?: '—' }}</td>
              <td>
                @if($e->is_stakeholder && ! $e->user_id)
                  {{-- Ticked, but with no login the queue can never reach them. --}}
                  <span class="badge badge-orange" title="No login account linked — this person cannot see or action their visit requests. Edit them to attach an account.">
                    <i class="ti ti-alert-triangle"></i> No login
                  </span>
                @elseif($e->is_stakeholder)
                  <span class="badge badge-blue"><i class="ti ti-bell"></i> Yes</span>
                @else
                  <span class="badge badge-gray">—</span>
                @endif
              </td>
              <td>
                @if($e->is_active)
                  <span class="badge badge-green"><i class="ti ti-circle-check"></i> Active</span>
                @else
                  <span class="badge badge-red"><i class="ti ti-circle-x"></i> Inactive</span>
                @endif
              </td>
              <td class="col-actions">
                <div class="action-group">
                  <a href="{{ route('admin.employees.edit', $e) }}" class="btn btn-secondary btn-sm btn-icon" title="Edit">
                    <i class="ti ti-pencil"></i>
                  </a>
                  <form method="POST" action="{{ route('admin.employees.toggle', $e) }}" class="inline-form">
                    @csrf @method('PATCH')
                    <button type="submit" class="btn btn-sm btn-icon {{ $e->is_active ? 'btn-danger' : 'btn-success' }}"
                            title="{{ $e->is_active ? 'Mark inactive' : 'Mark active' }}">
                      <i class="ti {{ $e->is_active ? 'ti-lock' : 'ti-lock-open' }}"></i>
                    </button>
                  </form>
                  <button type="button" class="btn btn-danger btn-sm btn-icon" title="Remove"
                          onclick="confirmDelete('{{ route('admin.employees.destroy', $e) }}', '{{ addslashes($e->name) }}')">
                    <i class="ti ti-trash"></i>
                  </button>
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="6">
              <div class="empty-state is-compact">
                <i class="ti ti-users"></i>
                <h3>No staff found</h3>
                <p>Try a different filter or <a href="{{ route('admin.employees.create') }}">add someone</a>.</p>
              </div>
            </td></tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if($employees->hasPages())
      <div class="pagination-bar">
        {{ $employees->links() }}
      </div>
    @endif
  </div>

  <div class="note note-footer">
    <i class="ti ti-info-circle"></i>
    <span>Removing someone keeps their past visits intact — they simply stop appearing when the front desk types a name.</span>
  </div>

  <style>
    .inline-form{display:inline;}
    @media(max-width:768px){ .search-wrap{max-width:100%;width:100%;margin-left:0;} }
  </style>

@endsection
