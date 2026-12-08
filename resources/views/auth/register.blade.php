<x-guest-layout>

  <h2 class="auth-title">Create account</h2>
  <p class="auth-sub">Register to access the system</p>

  <form method="POST" action="{{ route('register') }}">
    @csrf

    <div class="form-group">
      <label class="form-label" for="name">Full Name</label>
      <input id="name" type="text" name="name" class="form-control @error('name') is-invalid @enderror"
        value="{{ old('name') }}" required autofocus autocomplete="name" placeholder="Your name"/>
      @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="form-group">
      <label class="form-label" for="email">Email Address</label>
      <input id="email" type="email" name="email" class="form-control @error('email') is-invalid @enderror"
        value="{{ old('email') }}" required autocomplete="username" placeholder="you@example.com"/>
      @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="form-group">
      <label class="form-label" for="password">Password</label>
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
      <i class="ti ti-user-plus"></i> Create Account
    </button>
  </form>

  <div class="auth-footer">
    Already have an account? <a href="{{ route('login') }}" class="auth-link">Sign in</a>
  </div>

</x-guest-layout>
