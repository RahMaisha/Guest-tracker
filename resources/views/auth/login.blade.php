<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign In — Guest Tracker</title>
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.19.0/dist/tabler-icons.min.css"/>
<link rel="icon" type="image/png" href="/favicon.png">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}

@include('partials.tokens')

body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--surface-2);color:var(--ink);min-height:100vh;display:flex;}

/* -- Left panel -- */
.left{
  width:420px;flex-shrink:0;background:var(--brand);
  display:flex;flex-direction:column;justify-content:space-between;
  padding:var(--s-7) 44px;position:relative;overflow:hidden;
}
.left::before{
  content:'';position:absolute;top:-80px;right:-80px;
  width:320px;height:320px;border-radius:50%;
  background:rgba(255,255,255,.06);
}
.left::after{
  content:'';position:absolute;bottom:-60px;left:-60px;
  width:240px;height:240px;border-radius:50%;
  background:rgba(255,255,255,.05);
}
.left-brand{display:flex;align-items:center;gap:var(--s-3);position:relative;z-index:1;}
.left-logo{height:48px;width:auto;max-width:260px;object-fit:contain;filter:brightness(0) invert(1);}

.left-body{position:relative;z-index:1;}
.left-body h1{font-size:var(--fs-4xl);font-weight:700;color:var(--surface);line-height:1.3;letter-spacing:-.5px;margin-bottom:var(--s-3);}
.left-body p{font-size:var(--fs-lg);color:rgba(255,255,255,.7);line-height:1.7;}

.features{display:flex;flex-direction:column;gap:var(--s-3);margin-top:var(--s-6);}
.feature{display:flex;align-items:center;gap:var(--s-3);}
.feature-icon{width:34px;height:34px;background:rgba(255,255,255,.15);border-radius:var(--r-sm);display:flex;align-items:center;justify-content:center;font-size:var(--ic-md);color:var(--surface);flex-shrink:0;}
.feature-text{font-size:var(--fs-md);color:rgba(255,255,255,.8);}

.left-footer{position:relative;z-index:1;font-size:var(--fs-sm);color:rgba(255,255,255,.45);}

/* -- Right panel -- */
.right{flex:1;display:flex;align-items:center;justify-content:center;padding:var(--s-7) var(--s-5);}
.form-card{width:100%;max-width:400px;}

.form-card h2{font-size:var(--fs-3xl);font-weight:700;color:var(--ink);letter-spacing:-.4px;margin-bottom:var(--s-1);}
.form-card .subtitle{font-size:var(--fs-md);color:var(--ink-3);margin-bottom:var(--s-6);}

.form-group{display:flex;flex-direction:column;gap:5px;margin-bottom:var(--s-4);}
.form-label{font-size:var(--fs-sm);font-weight:600;color:var(--ink-2);}
.input-wrap{position:relative;}
.input-icon{position:absolute;left:11px;top:50%;transform:translateY(-50%);font-size:var(--ic-md);color:var(--ink-4);pointer-events:none;}
.form-control{
  width:100%;padding:10px var(--s-3) 10px var(--s-6);
  background:var(--surface);border:1.5px solid var(--border);border-radius:var(--r-sm);
  font-family:inherit;font-size:var(--fs-md);color:var(--ink);
  outline:none;transition:border-color var(--t),box-shadow var(--t);min-height:44px;
}
.form-control:focus{border-color:var(--brand);box-shadow:0 0 0 3px rgba(26,92,204,.12);}
.form-control::placeholder{color:var(--ink-4);}
.form-control.no-icon{padding-left:var(--s-3);}
.form-control.has-toggle{padding-right:44px;}
.is-invalid{border-color:var(--danger)!important;}
.invalid-feedback{font-size:var(--fs-xs);color:var(--danger);margin-top:3px;}

/* Show/hide password control inside the field. */
.pw-toggle{position:absolute;right:0;top:0;bottom:0;width:44px;
           background:none;border:none;cursor:pointer;color:var(--ink-4);
           display:flex;align-items:center;justify-content:center;
           font-size:var(--ic-lg);touch-action:manipulation;}
.pw-toggle:hover{color:var(--ink-2);}

.row-between{display:flex;justify-content:space-between;align-items:center;}
.form-hint{font-size:var(--fs-sm);color:var(--ink-3);}
.auth-link{font-size:var(--fs-sm);color:var(--brand);text-decoration:none;font-weight:500;}
.auth-link:hover{text-decoration:underline;}

.check-row{display:flex;align-items:center;gap:var(--s-2);margin-bottom:var(--s-5);}
.check-row input[type=checkbox]{width:15px;height:15px;accent-color:var(--brand);cursor:pointer;flex-shrink:0;}
.check-row label{font-size:var(--fs-md);color:var(--ink-2);cursor:pointer;}

.btn-submit{
  width:100%;padding:11px;background:var(--brand);color:var(--surface);
  border:none;border-radius:var(--r-sm);font-family:inherit;font-size:var(--fs-lg);font-weight:600;
  cursor:pointer;display:flex;align-items:center;justify-content:center;gap:var(--s-2);
  transition:background var(--t),box-shadow var(--t);min-height:46px;
  box-shadow:0 2px 8px rgba(26,92,204,.35);
}
.btn-submit:hover{background:var(--brand-dark);box-shadow:0 4px 14px rgba(26,92,204,.45);}

.alert{padding:10px var(--s-3);border-radius:var(--r-sm);font-size:var(--fs-md);margin-bottom:var(--s-5);display:flex;align-items:center;gap:var(--s-2);border:1px solid;}
.alert .ti{flex-shrink:0;font-size:var(--ic-md);}
.alert-danger{background:var(--danger-bg);color:var(--danger);border-color:var(--danger-border);}
.alert-success{background:var(--success-bg);color:var(--success);border-color:var(--success-border);}

.divider{height:1px;background:var(--border-light);margin:var(--s-5) 0;}
.auth-footer{text-align:center;font-size:var(--fs-md);color:var(--ink-3);}

@media(max-width:768px){
  .left{display:none;}
  .right{padding:var(--s-6) var(--s-5);}
}
</style>
</head>
<body>

{{-- Left Panel --}}
<div class="left">
  <div class="left-brand">
      <img src="/logo.png" alt="Guest Tracker" class="left-logo">
  </div>

  <div class="left-body">
    <h1>Manage your clients with clarity.</h1>
    <p>A secure, fast system for tracking guest intake, history, and engagement records.</p>
    <div class="features">
      <div class="feature">
        <div class="feature-icon"><i class="ti ti-users"></i></div>
        <div class="feature-text">Complete client history & profiles</div>
      </div>
      <div class="feature">
        <div class="feature-icon"><i class="ti ti-chart-bar"></i></div>
        <div class="feature-text">Dashboard with live statistics</div>
      </div>
      <div class="feature">
        <div class="feature-icon"><i class="ti ti-file-spreadsheet"></i></div>
        <div class="feature-text">One-click Excel export</div>
      </div>
      <div class="feature">
        <div class="feature-icon"><i class="ti ti-shield-lock"></i></div>
        <div class="feature-text">Role-based access control</div>
      </div>
    </div>
  </div>

  <div class="left-footer">© {{ date('Y') }} Guest Tracker. All rights reserved.</div>
</div>

{{-- Right Panel --}}
<div class="right">
  <div class="form-card">

    <h2>Welcome back</h2>
    <p class="subtitle">Sign in to access your workspace</p>

    @if (session('status'))
      <div class="alert alert-success"><i class="ti ti-circle-check"></i> {{ session('status') }}</div>
    @endif

    @if ($errors->any())
      <div class="alert alert-danger">
        <i class="ti ti-alert-circle"></i>
        <div>{{ $errors->first() }}</div>
      </div>
    @endif

    <form method="POST" action="{{ route('login') }}">
      @csrf

      <div class="form-group">
        <label class="form-label" for="email">Email Address</label>
        <div class="input-wrap">
          <i class="ti ti-mail input-icon"></i>
          <input id="email" type="email" name="email"
            class="form-control @error('email') is-invalid @enderror"
            value="{{ old('email') }}" required autofocus autocomplete="username"
            placeholder="you@example.com"/>
        </div>
        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>

      <div class="form-group">
        <div class="row-between">
          <label class="form-label" for="password">Password</label>
          {{-- Only offer the emailed reset when mail can actually leave the
               server. With MAIL_MAILER=log the link told people to check an
               inbox that never receives anything — an admin resetting the
               password from Manage Users is the real recovery path here. --}}
          @if (Route::has('password.request') && config('mail.default') !== 'log')
            <a href="{{ route('password.request') }}" class="auth-link">Forgot password?</a>
          @endif
        </div>
          <div class="input-wrap">
              <i class="ti ti-lock input-icon"></i>
              <input id="password" type="password" name="password"
                     class="form-control has-toggle @error('password') is-invalid @enderror"
                     required autocomplete="current-password" placeholder="••••••••"/>
              <button type="button" class="pw-toggle" onclick="togglePassword()">
                  <i class="ti ti-eye" id="eyeIcon"></i>
              </button>
          </div>
        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>

      <div class="check-row">
        <input id="remember_me" type="checkbox" name="remember"/>
        <label for="remember_me">Keep me signed in</label>
      </div>

      <button type="submit" class="btn-submit">
        <i class="ti ti-login"></i> Sign In
      </button>

      @if (config('mail.default') === 'log')
        <div class="auth-footer">
          Forgotten your password? Ask an administrator to reset it for you.
        </div>
      @endif

    </form>

  </div>
</div>
<script>
    function togglePassword() {
        const input = document.getElementById('password');
        const icon  = document.getElementById('eyeIcon');
        const btn   = icon.closest('button');
        if (input.type === 'password') {
            input.type = 'text';
            icon.className = 'ti ti-eye-off';
            btn.style.color = '#1A5CCC';
        } else {
            input.type = 'password';
            icon.className = 'ti ti-eye';
            btn.style.color = '#96AABF';
        }
    }
</script>

</body>
</html>
