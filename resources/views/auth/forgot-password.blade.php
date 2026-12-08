<x-guest-layout>

  <h2 class="auth-title">Reset password</h2>
  <p class="auth-sub">Enter your email and we'll send a reset link.</p>

  @if (session('status'))
    <div class="alert alert-success"><i class="ti ti-circle-check"></i> {{ session('status') }}</div>
  @endif

  <form method="POST" action="{{ route('password.email') }}">
    @csrf
    <div class="form-group">
      <label class="form-label" for="email">Email Address</label>
      <input id="email" type="email" name="email" class="form-control @error('email') is-invalid @enderror"
        value="{{ old('email') }}" required autofocus placeholder="you@example.com"/>
      @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <button type="submit" class="btn btn-primary">
      <i class="ti ti-send"></i> Send Reset Link
    </button>
  </form>

  <div class="auth-footer">
    <a href="{{ route('login') }}" class="auth-link"><i class="ti ti-arrow-left"></i> Back to login</a>
  </div>

</x-guest-layout>
