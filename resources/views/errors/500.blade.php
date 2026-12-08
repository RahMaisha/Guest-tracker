<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>500 — Server Error</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700&display=swap" rel="stylesheet"/>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.19.0/dist/tabler-icons.min.css"/>
    <style>
        *{box-sizing:border-box;margin:0;padding:0}

        @include('partials.tokens')

        body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--surface-2);color:var(--ink);
             min-height:100vh;display:flex;align-items:center;justify-content:center;padding:var(--s-5);}
        .card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);
              padding:var(--s-7) var(--s-6);text-align:center;max-width:440px;width:100%;box-shadow:var(--shadow-md);}
        .icon{font-size:var(--ic-hero);color:var(--danger);margin-bottom:var(--s-4);}
        h1{font-size:var(--fs-4xl);font-weight:700;color:var(--danger);margin-bottom:var(--s-2);}
        h2{font-size:var(--fs-2xl);font-weight:600;color:var(--ink);margin-bottom:var(--s-2);}
        p{font-size:var(--fs-lg);color:var(--ink-3);line-height:1.6;margin-bottom:var(--s-6);}
        a{display:inline-flex;align-items:center;gap:var(--s-1);padding:11px var(--s-5);background:var(--brand);
          color:var(--surface);border-radius:var(--r-sm);font-size:var(--fs-lg);font-weight:600;
          text-decoration:none;min-height:46px;}
        a:hover{background:var(--brand-dark);}
    </style>
</head>
<body>
<div class="card">
    <div class="icon"><i class="ti ti-alert-triangle"></i></div>
    <h1>500</h1>
    <h2>Server Error</h2>
    <p>Something went wrong on our end. Please try again or contact your administrator.</p>
    <a href="/"><i class="ti ti-arrow-left"></i> Back to Dashboard</a>
</div>
</body>
</html>
