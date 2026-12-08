{{-- Shown when a route behind the `password.confirm` middleware is opened.
     The controller referenced this view but it did not exist. --}}
<x-guest-layout>

  <h2 class="auth-title">Confirm your password</h2>
  <p class="auth-sub">This is a secure area. Please confirm your password before continuing.</p>

  <form method="POST" action="{{ route('password.confirm') }}">
    @csrf

    <div class="form-group">
      <label class="form-label" for="password">Password</label>
      <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror"
             required autocomplete="current-password" autofocus placeholder="••••••••"/>
      @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <button type="submit" class="btn btn-primary">
      <i class="ti ti-lock-open"></i> Confirm
    </button>
  </form>

</x-guest-layout>
