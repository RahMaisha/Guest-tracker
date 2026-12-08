@extends('layouts.app')

@section('title', 'My Account')
@section('topbar-title', 'My Account')
@section('topbar-sub', auth()->user()->email)

@section('content')
{{-- Rebuilt on the app layout. This page used <x-app-layout>, which renders
     layouts/app — a @yield layout with no {{ $slot }} — so the whole page
     came out blank while still showing the sidebar. --}}
<div class="page-slim stack">

  @if(session('status') === 'profile-updated')
    <div class="alert alert-success"><i class="ti ti-circle-check"></i> Your details were saved.</div>
  @endif
  @if(session('status') === 'password-updated')
    <div class="alert alert-success"><i class="ti ti-circle-check"></i> Your password was changed.</div>
  @endif

  {{-- ── Your details ────────────────────────────────────────────── --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-user-circle"></i>
      <div class="card-head-text">
        <div class="card-title">Your Details</div>
        <div class="card-sub">Name and sign-in email</div>
      </div>
    </div>
    <div class="card-body">
      <form method="POST" action="{{ route('profile.update') }}" class="form-stack">
        @csrf @method('PATCH')

        <div class="form-group">
          <label class="form-label" for="name">Full Name <span class="req">*</span></label>
          <input id="name" type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                 value="{{ old('name', $user->name) }}" required autocomplete="name"/>
          @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="form-group">
          <label class="form-label" for="email">Email Address <span class="req">*</span></label>
          <input id="email" type="email" name="email" class="form-control @error('email') is-invalid @enderror"
                 value="{{ old('email', $user->email) }}" required autocomplete="username"/>
          @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
          <div class="form-hint">You sign in with this address.</div>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><i class="ti ti-check"></i> Save Details</button>
        </div>
      </form>
    </div>
  </div>

  {{-- ── Password ────────────────────────────────────────────────── --}}
  <div class="card">
    <div class="card-header">
      <i class="ti ti-lock"></i>
      <div class="card-head-text">
        <div class="card-title">Change Password</div>
        <div class="card-sub">Use a long password you do not use elsewhere</div>
      </div>
    </div>
    <div class="card-body">
      <form method="POST" action="{{ route('password.update') }}" class="form-stack">
        @csrf @method('PUT')

        <div class="form-group">
          <label class="form-label" for="current_password">Current Password <span class="req">*</span></label>
          <input id="current_password" type="password" name="current_password" autocomplete="current-password"
                 class="form-control @error('current_password', 'updatePassword') is-invalid @enderror"/>
          @error('current_password', 'updatePassword')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="form-group">
          <label class="form-label" for="new_password">New Password <span class="req">*</span></label>
          <input id="new_password" type="password" name="password" autocomplete="new-password"
                 placeholder="Min. 8 characters"
                 class="form-control @error('password', 'updatePassword') is-invalid @enderror"/>
          @error('password', 'updatePassword')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="form-group">
          <label class="form-label" for="password_confirmation">Confirm New Password <span class="req">*</span></label>
          <input id="password_confirmation" type="password" name="password_confirmation"
                 autocomplete="new-password" class="form-control"/>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><i class="ti ti-check"></i> Change Password</button>
        </div>
      </form>
    </div>
  </div>

  <div class="note note-footer">
    <i class="ti ti-info-circle"></i>
    <span>
      Accounts are created and removed by an administrator from
      @if(auth()->user()->isAdmin())
        <a href="{{ route('admin.users.index') }}">Manage Users</a>.
      @else
        Manage Users. Ask an admin if you need your access changed.
      @endif
    </span>
  </div>

</div>

<style>
  .form-stack{display:flex;flex-direction:column;gap:var(--s-3);}
</style>
@endsection
