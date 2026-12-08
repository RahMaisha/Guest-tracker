@extends('layouts.app')

@section('title', 'Manage Users')
@section('topbar-title', 'User Management')
@section('topbar-sub', 'Admin only')

@section('topbar-actions')
  <a href="{{ route('admin.users.create') }}" class="btn btn-primary btn-sm">
    <i class="ti ti-user-plus"></i> Add User
  </a>
@endsection

@section('content')
<div class="card">
  <div class="table-scroll">
    <table class="data-table">
      <thead>
        <tr>
          <th>Name</th>
          <th>Email</th>
          <th>Role</th>
          <th>Status</th>
          <th>Created</th>
          <th class="th-actions">Actions</th>
        </tr>
      </thead>
      <tbody>
        @foreach($users as $user)
          <tr>
            <td>
              <div class="cell-person">
                <div class="avatar-sm {{ $user->isAdmin() ? 'is-brand' : '' }}">
                  {{ strtoupper(substr($user->name,0,1)) }}
                </div>
                <div>
                  <div class="col-name">{{ $user->name }}</div>
                  @if($user->id === auth()->id())
                    <div class="is-you">You</div>
                  @endif
                </div>
              </div>
            </td>
            <td class="col-mono">{{ $user->email }}</td>
            <td>
              @if($user->isAdmin())
                <span class="badge badge-blue"><i class="ti ti-shield"></i> Admin</span>
              @else
                <span class="badge badge-gray"><i class="ti ti-user"></i> Staff</span>
              @endif
            </td>
            <td>
              @if($user->is_active)
                <span class="badge badge-green"><i class="ti ti-circle-check"></i> Active</span>
              @else
                <span class="badge badge-red"><i class="ti ti-circle-x"></i> Inactive</span>
              @endif
            </td>
            <td class="col-muted">{{ $user->created_at->format('d M Y') }}</td>
            <td class="col-actions">
              <div class="action-group">
                <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-secondary btn-sm btn-icon" title="Edit">
                  <i class="ti ti-pencil"></i>
                </a>
                  @if($user->id !== auth()->id())
                      <form method="POST" action="{{ route('admin.users.toggle', $user) }}" class="inline-form">
                          @csrf @method('PATCH')
                          <button type="submit" class="btn btn-sm btn-icon {{ $user->is_active ? 'btn-danger' : 'btn-success' }}"
                                  title="{{ $user->is_active ? 'Deactivate' : 'Activate' }}">
                              <i class="ti {{ $user->is_active ? 'ti-lock' : 'ti-lock-open' }}"></i>
                          </button>
                      </form>
                      <button type="button" class="btn btn-danger btn-sm btn-icon" title="Delete"
                              onclick="confirmDelete('{{ route('admin.users.destroy', $user) }}', '{{ addslashes($user->name) }}')">
                          <i class="ti ti-trash"></i>
                      </button>
                  @endif
              </div>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>

<style>
  .inline-form{display:inline;}
  .is-you{font-size:var(--fs-2xs);color:var(--brand);}
</style>
@endsection
