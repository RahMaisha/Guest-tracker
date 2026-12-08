@extends('layouts.app')

@section('title', 'Edit — ' . $user->name)
@section('topbar-title', 'Edit User')
@section('topbar-sub', $user->name)

@section('topbar-actions')
  <a href="{{ route('admin.users.index') }}" class="btn btn-secondary btn-sm">
    <i class="ti ti-arrow-left"></i> Back
  </a>
@endsection

@section('content')
<div class="page-slim">
  <div class="card">
    <div class="card-header">
      <i class="ti ti-user-edit"></i>
      <span class="card-title">Edit Account</span>
    </div>
    <div class="card-body">
      <form method="POST" action="{{ route('admin.users.update', $user) }}" class="form-stack">
        @csrf @method('PUT')

        <div class="form-group">
          <label class="form-label">Full Name <span class="req">*</span></label>
          <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
            value="{{ old('name', $user->name) }}"/>
          @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="form-group">
          <label class="form-label">Email Address <span class="req">*</span></label>
          <input type="email" name="email" class="form-control @error('email') is-invalid @enderror"
            value="{{ old('email', $user->email) }}"/>
          @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="form-group">
          <label class="form-label">Role</label>
          <select name="role" class="form-control" {{ $user->id === auth()->id() ? 'disabled' : '' }}>
            <option value="staff" {{ old('role', $user->role) === 'staff' ? 'selected' : '' }}>Staff (Front Desk)</option>
            <option value="admin" {{ old('role', $user->role) === 'admin' ? 'selected' : '' }}>Admin</option>
          </select>
          @if($user->id === auth()->id())
            <input type="hidden" name="role" value="{{ $user->role }}">
            <div class="form-hint">You cannot change your own role.</div>
          @endif
        </div>

        <div class="form-group">
          <label class="form-label">Account Status</label>
          <label class="opt-row" for="is_active">
            <input type="checkbox" name="is_active" id="is_active" value="1"
              {{ old('is_active', $user->is_active) ? 'checked' : '' }}
              {{ $user->id === auth()->id() ? 'disabled' : '' }}>
            <span>Active — can log in</span>
          </label>
          @if($user->id === auth()->id())
            <input type="hidden" name="is_active" value="1">
            <div class="form-hint">You cannot deactivate your own account.</div>
          @endif
        </div>

        <div class="divider"></div>

        <div class="eyebrow">Change Password (leave blank to keep current)</div>

        <div class="form-group">
          <label class="form-label">New Password</label>
          <input type="password" name="password" class="form-control @error('password') is-invalid @enderror"
            placeholder="Min. 8 characters"/>
          @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="form-group">
          <label class="form-label">Confirm New Password</label>
          <input type="password" name="password_confirmation" class="form-control"/>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><i class="ti ti-check"></i> Save Changes</button>
          <a href="{{ route('admin.users.index') }}" class="btn btn-secondary">Cancel</a>
        </div>

      </form>
    </div>
  </div>
</div>

<style>
  .form-stack{display:flex;flex-direction:column;gap:var(--s-3);}
</style>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelector('.form-control')?.focus();
    });
</script>

@endsection
