{{-- The screen the password-reset email links to.

     This view did not exist, so `GET reset-password/{token}` — the link in
     every reset email — returned a 500 and the "Forgot password?" flow was a
     dead end. --}}
<x-guest-layout>

  <h2 class="auth-title">Choose a new password</h2>
  <p class="auth-sub">Set a password you don't use anywhere else.</p>

  @if ($errors->any())
    <div class="alert alert-danger"><i class="ti ti-alert-circle"></i> {{ $errors->first() }}</div>
  @endif

  <form method="POST" action="{{ route('password.store') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $request->route('token') }}">

    <div class="form-group">
      <label class="form-label" for="email">Email Address</label>
      <input id="email" type="email" name="email" class="form-control @error('email') is-invalid @enderror"
             value="{{ old('email', $request->email) }}" required autofocus autocomplete="username"/>
      @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="form-group">
      <label class="form-label" for="password">New Password</label>
      <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror"
             required autocomplete="new-password" placeholder="Min. 8 characters"/>
      @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="form-group">
      <label class="form-label" for="password_confirmation">Confirm Password</label>
      <input id="password_confirmation" type="password" name="password_confirmation"
             class="form-control" required autocomplete="new-password" placeholder="Repeat password"/>
    </div>

    <button type="submit" class="btn btn-primary">
      <i class="ti ti-check"></i> Save New Password
    </button>
  </form>

  <div class="auth-footer">
    <a href="{{ route('login') }}" class="auth-link"><i class="ti ti-arrow-left"></i> Back to login</a>
  </div>

</x-guest-layout>
