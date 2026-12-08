{{-- Referenced by EmailVerificationPromptController but missing. Only reached
     if email verification is switched on for the User model. --}}
<x-guest-layout>

  <h2 class="auth-title">Verify your email</h2>
  <p class="auth-sub">
    Thanks for signing up. Please confirm your email address by clicking the link we just sent you.
  </p>

  @if (session('status') == 'verification-link-sent')
    <div class="alert alert-success">
      <i class="ti ti-circle-check"></i> A new verification link has been sent to your email address.
    </div>
  @endif

  <form method="POST" action="{{ route('verification.send') }}">
    @csrf
    <button type="submit" class="btn btn-primary">
      <i class="ti ti-mail-forward"></i> Resend Verification Email
    </button>
  </form>

  <div class="divider"></div>

  <form method="POST" action="{{ route('logout') }}">
    @csrf
    <button type="submit" class="btn btn-secondary">
      <i class="ti ti-logout"></i> Sign Out
    </button>
  </form>

</x-guest-layout>
