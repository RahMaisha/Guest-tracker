<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Guest Tracker') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"/>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"/>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.19.0/dist/tabler-icons.min.css"/>
    <link rel="icon" type="image/png" href="/favicon.png">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}

        @include('partials.tokens')

        body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--surface-2);color:var(--ink);
             min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:var(--s-5);}
        .guest-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);
                    padding:var(--s-6);width:100%;max-width:400px;box-shadow:var(--shadow-md);}
        .guest-logo{display:flex;align-items:center;gap:var(--s-2);justify-content:center;margin-bottom:var(--s-6);}
        .brand-mark{width:38px;height:38px;background:var(--brand);border-radius:var(--r-sm);display:flex;
                    align-items:center;justify-content:center;color:var(--surface);font-size:var(--fs-xl);font-weight:700;}
        .brand-name{font-size:var(--fs-xl);font-weight:700;color:var(--ink);letter-spacing:-.3px;}

        /* Card heading — was an inline style on each auth view. */
        .auth-title{font-size:var(--fs-xl);font-weight:700;color:var(--ink);margin-bottom:var(--s-1);}
        .auth-sub{font-size:var(--fs-md);color:var(--ink-3);margin-bottom:var(--s-5);}

        /* Form, button and alert shapes, matching the signed-in app.
           These classes are used by the auth views but were missing here,
           so Register and Reset Password rendered unstyled. */
        .form-group{display:flex;flex-direction:column;gap:5px;margin-bottom:var(--s-4);}
        .form-label{font-size:var(--fs-sm);font-weight:600;color:var(--ink-2);}
        .form-control{width:100%;padding:10px var(--s-3);background:var(--surface);border:1.5px solid var(--border);
                      border-radius:var(--r-sm);font-family:inherit;font-size:var(--fs-md);color:var(--ink);
                      outline:none;transition:border-color var(--t),box-shadow var(--t);min-height:44px;}
        .form-control:focus{border-color:var(--brand);box-shadow:0 0 0 3px rgba(26,92,204,.12);}
        .form-control::placeholder{color:var(--ink-4);}
        .is-invalid{border-color:var(--danger)!important;}
        .invalid-feedback{font-size:var(--fs-xs);color:var(--danger);margin-top:3px;}

        .btn{display:inline-flex;align-items:center;justify-content:center;gap:var(--s-1);padding:9px var(--s-4);
             border-radius:var(--r-sm);font-family:inherit;font-size:var(--fs-md);font-weight:600;cursor:pointer;
             border:none;transition:all var(--t);text-decoration:none;width:100%;min-height:44px;}
        .btn .ti{font-size:var(--ic-md);}
        .btn-primary{background:var(--brand);color:var(--surface);box-shadow:0 1px 3px rgba(26,92,204,.3);}
        .btn-primary:hover{background:var(--brand-dark);}
        .btn-secondary{background:var(--surface);color:var(--ink-2);border:1px solid var(--border);}
        .btn-secondary:hover{background:var(--surface-2);}

        .alert{padding:10px var(--s-3);border-radius:var(--r-sm);font-size:var(--fs-md);margin-bottom:var(--s-4);
               display:flex;align-items:center;gap:var(--s-2);}
        .alert-success{background:var(--success-bg);color:var(--success);border:1px solid var(--success-border);}
        .alert-danger{background:var(--danger-bg);color:var(--danger);border:1px solid var(--danger-border);}

        .auth-link{font-size:var(--fs-sm);color:var(--brand);text-decoration:none;display:inline-flex;align-items:center;gap:var(--s-1);}
        .auth-link:hover{text-decoration:underline;}
        .auth-link .ti{font-size:var(--ic-xs);}
        .auth-footer{text-align:center;margin-top:var(--s-5);font-size:var(--fs-sm);color:var(--ink-3);}
        .divider{height:1px;background:var(--border-light);margin:var(--s-5) 0;}
    </style>
</head>
<body>
    <div class="guest-card">
        <div class="guest-logo">
            <div class="brand-mark">G</div>
            <div class="brand-name">Guest Tracker</div>
        </div>
        {{ $slot }}
    </div>
</body>
</html>
