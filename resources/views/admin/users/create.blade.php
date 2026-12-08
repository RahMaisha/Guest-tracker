@extends('layouts.app')

@section('title', 'Add User')
@section('topbar-title', 'Add User')

@section('topbar-actions')
  <a href="{{ route('admin.users.index') }}" class="btn btn-secondary btn-sm">
    <i class="ti ti-arrow-left"></i> Back
  </a>
@endsection

@section('content')
<div class="page-slim">
  <div class="card">
    <div class="card-header">
      <i class="ti ti-user-plus"></i>
      <span class="card-title">New Account</span>
    </div>
    <div class="card-body">
      <form method="POST" action="{{ route('admin.users.store') }}" class="form-stack">
        @csrf

        <div class="form-group">
          <label class="form-label">Full Name <span class="req">*</span></label>
          <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
            value="{{ old('name') }}" placeholder="Staff member name"/>
          @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="form-group">
          <label class="form-label">Email Address <span class="req">*</span></label>
          <input type="email" name="email" class="form-control @error('email') is-invalid @enderror"
            value="{{ old('email') }}" placeholder="staff@example.com"/>
          @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="form-group">
          <label class="form-label">Role <span class="req">*</span></label>
          <select name="role" class="form-control @error('role') is-invalid @enderror">
            <option value="staff" {{ old('role','staff') === 'staff' ? 'selected' : '' }}>Staff (Front Desk)</option>
            <option value="admin" {{ old('role') === 'admin' ? 'selected' : '' }}>Admin</option>
          </select>
          @error('role')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="form-group">
          <label class="form-label">Password <span class="req">*</span></label>
          <input type="password" name="password" class="form-control @error('password') is-invalid @enderror"
            placeholder="Min. 8 characters"/>
          @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="form-group">
          <label class="form-label">Confirm Password <span class="req">*</span></label>
          <input type="password" name="password_confirmation" class="form-control" placeholder="Repeat password"/>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><i class="ti ti-check"></i> Create Account</button>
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
