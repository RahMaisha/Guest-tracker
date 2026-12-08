<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body{margin:0;padding:0;background:#F5F7FB;font-family:Arial,Helvetica,sans-serif;}
        .wrap{max-width:480px;margin:0 auto;padding:32px 16px;}
        .card{background:#fff;border-radius:14px;overflow:hidden;border:1px solid #DDE4EE;}
        .header{background:#1A5CCC;padding:24px 28px;}
        .header h1{color:#fff;font-size:18px;margin:0;font-weight:700;}
        .body{padding:28px;}
        .badge{display:inline-block;padding:4px 12px;border-radius:20px;font-size:12px;font-weight:700;margin-bottom:16px;}
        .badge-today{background:#FEF1F1;color:#C8292B;}
        .badge-tomorrow{background:#FEF3E2;color:#B45309;}
        .client-name{font-size:20px;font-weight:700;color:#0D1B2E;margin:0 0 4px;}
        .meta{font-size:13px;color:#5E7490;margin-bottom:20px;}
        .row{padding:10px 0;border-bottom:1px solid #EEF2F8;font-size:13px;}
        .row strong{color:#2E4057;}
        .btn{display:inline-block;background:#1A5CCC;color:#fff !important;text-decoration:none;padding:12px 24px;border-radius:8px;font-size:14px;font-weight:600;margin-top:20px;}
        .footer{text-align:center;font-size:11px;color:#96AABF;padding:20px;}
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <div class="header">
            <h1>Follow-up Reminder</h1>
        </div>
        <div class="body">
      <span class="badge {{ $urgency === 'today' ? 'badge-today' : 'badge-tomorrow' }}">
        {{ $urgency === 'today' ? 'DUE TODAY' : 'DUE TOMORROW' }}
      </span>

            <p class="client-name">{{ $client->name }}</p>
            <p class="meta">Follow-up date: {{ $client->followup_date->format('d M Y') }}</p>

            @if($client->phone)
                <div class="row"><strong>Phone:</strong> {{ $client->phone }}</div>
            @endif
            @if($client->industry)
                <div class="row"><strong>Type of Guest:</strong> {{ $client->industry }}</div>
            @endif
            @if($client->next_step)
                <div class="row"><strong>Next Step:</strong> {{ $client->next_step }}</div>
            @endif

            <a href="{{ route('clients.show', $client->id) }}" class="btn">View Client Record</a>
        </div>
    </div>
    <div class="footer">
        Guest Tracker — automated reminder
    </div>
</div>
</body>
</html>
