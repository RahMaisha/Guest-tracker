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
body{font-family:'Plus Jakarta Sans',sans-serif;background:#F5F7FB;color:#0D1B2E;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;}
.card{background:#fff;border:1px solid #DDE4EE;border-radius:14px;padding:36px 40px;width:100%;max-width:420px;box-shadow:0 4px 14px rgba(13,27,46,.09);}
.logo{display:flex;align-items:center;gap:10px;justify-content:center;margin-bottom:28px;}
.brand-mark{width:40px;height:40px;background:#1A5CCC;border-radius:8px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:18px;font-weight:700;flex-shrink:0;}
.brand-name{font-size:16px;font-weight:700;color:#0D1B2E;letter-spacing:-.3px;}
.brand-sub{font-size:11px;color:#5E7490;}
.form-group{display:flex;flex-direction:column;gap:5px;margin-bottom:16px;}
.form-label{font-size:12px;font-weight:600;color:#2E4057;}
.form-control{width:100%;padding:9px 12px;background:#fff;border:1.5px solid #DDE4EE;border-radius:6px;font-family:inherit;font-size:13.5px;color:#0D1B2E;outline:none;transition:border-color 150ms,box-shadow 150ms;}
.form-control:focus{border-color:#1A5CCC;box-shadow:0 0 0 3px rgba(26,92,204,.12);}
.form-control::placeholder{color:#96AABF;}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:9px 18px;border-radius:6px;font-family:inherit;font-size:13.5px;font-weight:600;cursor:pointer;border:none;transition:all 150ms;text-decoration:none;width:100%;}
.btn-primary{background:#1A5CCC;color:#fff;box-shadow:0 1px 3px rgba(26,92,204,.3);}
.btn-primary:hover{background:#1348A8;}
.btn-secondary{background:#fff;color:#2E4057;border:1px solid #DDE4EE;}
.btn-secondary:hover{background:#F5F7FB;}
.alert{padding:10px 14px;border-radius:6px;font-size:13px;margin-bottom:16px;display:flex;align-items:center;gap:8px;}
.alert-success{background:#E8F7EF;color:#0D8A4E;border:1px solid #9ddfc0;}
.alert-danger{background:#FEF1F1;color:#C8292B;border:1px solid #f5c2c2;}
.invalid-feedback{font-size:11px;color:#C8292B;margin-top:3px;}
.is-invalid{border-color:#C8292B!important;}
.divider{height:1px;background:#EEF2F8;margin:20px 0;}
.auth-link{font-size:12.5px;color:#1A5CCC;text-decoration:none;}
.auth-link:hover{text-decoration:underline;}
.auth-footer{text-align:center;margin-top:20px;font-size:12.5px;color:#5E7490;}
.check-row{display:flex;align-items:center;gap:8px;margin-bottom:16px;}
.check-row input[type=checkbox]{width:15px;height:15px;accent-color:#1A5CCC;cursor:pointer;}
.check-row label{font-size:13px;color:#2E4057;cursor:pointer;}
</style>
</head>
<body>
<div class="card">
  <div class="logo">
    <div class="brand-mark">G</div>
    <div>
      <div class="brand-name">Guest Tracker</div>
      <div class="brand-sub">Client Records System</div>
    </div>
  </div>
  {{ $slot }}
</div>
</body>
</html>
