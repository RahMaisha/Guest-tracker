@extends('layouts.app')

@section('title', 'New Entry')
@section('topbar-title', 'New Entry')
@section('topbar-sub', 'Logging a guest')

@section('topbar-actions')
  <a href="{{ route('clients.index') }}" class="btn btn-secondary btn-sm">
    <i class="ti ti-arrow-left"></i> Back
  </a>
@endsection

@section('content')
<div class="page-form stack">

  {{-- Fields dropped after checking usage across the 129 existing records:
         Alternate Number  — identical to Phone on all 114, differed on none
         Office Phone/Email, Challenges, History, Next Meeting Agenda — never used
         Visit Purpose     — duplicated Meeting Purpose
       The columns are retained and any existing values still show on the
       guest record; they are simply no longer asked for on entry. --}}
  <div class="note note-info">
    <i class="ti ti-info-circle"></i>
    <span>Only the <strong>name</strong> is required. Sections 3 and 4 are optional and can be completed later.</span>
  </div>

  <form method="POST" action="{{ route('clients.store') }}" class="stack">

    @csrf

    {{-- ── 1 · Demographics & contact ────────────────────────────────── --}}
    <div class="card">
      <div class="card-header">
        <div class="section-badge">1</div>
        <div class="card-head-text">
          <div class="card-title">Demographics &amp; Contact Information</div>
          <div class="card-sub">Guest identity, check-in and badge</div>
        </div>
      </div>
      <div class="card-body">
        <div class="form-grid">

          <div class="form-group col-span-2">
            <label class="form-label">Client / Company Name <span class="req">*</span></label>
            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
              value="{{ old('name') }}" placeholder="Full name or company name"/>
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <div class="form-group">
            <label class="form-label">Phone Number</label>
            <input type="tel" name="phone" id="phoneInput" class="form-control" value="{{ old('phone') }}"
                   placeholder="+880 17 0000 0000" autocomplete="off"/>
            <div class="form-hint">Start here — if they've been before, we'll find them.</div>
          </div>

          <div class="form-group">
            <label class="form-label">Guest Name <span class="form-hint">(the person here)</span></label>
            <input type="text" name="contact" class="form-control" value="{{ old('contact') }}"
                   placeholder="Name of the person visiting"/>
          </div>

          {{-- Already-on-file / watchlist warning. Fires as soon as a known
               number is typed, so a regular doesn't become a second record and
               a flagged guest can't slip through unnoticed. --}}
          <div class="form-group col-span-2" id="dupeBox" hidden>
            <div class="dupe-card">
              <div class="dupe-head">
                <i class="ti ti-user-search"></i>
                <span id="dupeTitle">This number is already on file</span>
              </div>
              <div id="dupeList"></div>
              <div class="dupe-foot">
                If this is a different person, continue completing the form.
              </div>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Designation</label>
            <input type="text" name="designation" class="form-control" list="designation-opts"
                   value="{{ old('designation') }}" placeholder="e.g. Managing Director"/>
            <datalist id="designation-opts">
              <option value="CEO"/>
              <option value="Vice-Chairman"/>
              <option value="Managing Director"/>
              <option value="Director"/>
              <option value="Manager"/>
              <option value="Legal Executive"/>
              <option value="Others"/>
            </datalist>
          </div>

          <div class="form-group">
            <label class="form-label">Check-in Time</label>

            {{-- Nothing to fill in: the server stamps the moment you save. --}}
            <div id="autoTimeBox" class="autoset" @if(old('intake_at')) hidden @endif>
              <i class="ti ti-clock-check"></i>
              <div class="autoset-body">
                <div class="autoset-now" id="liveClock">—</div>
                <div class="autoset-sub">Recorded automatically on save</div>
              </div>
              <button type="button" class="autoset-btn" onclick="setManualTime(true)">Change</button>
            </div>

            <div id="manualTimeBox" @unless(old('intake_at')) hidden @endunless>
              <input type="datetime-local" name="intake_at" id="intakeAt" class="form-control"
                value="{{ old('intake_at', now()->format('Y-m-d\TH:i')) }}"
                @unless(old('intake_at')) disabled @endunless />
              <div class="form-hint">
                <a href="#" onclick="setManualTime(false); return false;">
                  Use current time instead
                </a>
              </div>
            </div>
          </div>

          <x-card-picker :cards="$availableCards" :selected="old('id_card_id')" />

        </div>
      </div>
    </div>

    {{-- ── 2 · Visit details ─────────────────────────────────────────── --}}
    <div class="card">
      <div class="card-header">
        <div class="section-badge">2</div>
        <div class="card-head-text">
          <div class="card-title">Visit Details</div>
          <div class="card-sub">Who they are meeting and why</div>
        </div>
      </div>
      <div class="card-body">
        <div class="form-grid">

          <div class="form-group">
            <label class="form-label">Who Are They Visiting</label>
            <x-host-picker :value="old('visiting_person')" :id-value="old('host_id')" />
            <div class="form-hint">Type a few letters — matching staff appear instantly</div>
          </div>

          <div class="form-group">
            <label class="form-label">Organization / Department</label>
            <input type="text" name="organization" class="form-control" list="org-opts"
              value="{{ old('organization') }}" placeholder="Select or type..."/>
            <datalist id="org-opts">
              @foreach(config('guestcrm.organizations') as $org)
                <option value="{{ $org }}"/>
              @endforeach
            </datalist>
          </div>

          <div class="form-group col-span-2">
            <label class="form-label">Meeting Purpose</label>
            <input type="text" name="meeting_purpose" class="form-control"
              value="{{ old('meeting_purpose') }}"
              placeholder="e.g. Property viewing, Initial consultation, Follow-up discussion..."/>
            <div class="form-hint">Leave blank if they have no specific person to meet — they will be recorded as a Visitor.</div>
          </div>

        </div>
      </div>
    </div>

    {{-- ── 3 · Meeting outcome ───────────────────────────────────────── --}}
    <details class="card opt-card">
      <summary class="card-header">
        <div class="section-badge">3</div>
        <div class="card-head-text">
          <div class="card-title">Meeting Outcome</div>
          <div class="card-sub">Usually completed after the meeting</div>
        </div>
        <i class="ti ti-chevron-down opt-chev"></i>
      </summary>
      <div class="card-body">
        <div class="form-grid">
          <div class="form-group col-span-2">
            <label class="form-label">Meeting Notes / Highlights</label>
            <textarea name="meeting_notes" class="form-control"
              placeholder="Key points discussed">{{ old('meeting_notes') }}</textarea>
          </div>
          <div class="form-group col-span-2">
            <label class="form-label">Next Step After Meeting</label>
            <textarea name="next_step" class="form-control"
              placeholder="Agreed action, owner, and anything to prepare for next time">{{ old('next_step') }}</textarea>
          </div>
          <div class="form-group col-span-2">
            <label class="form-label">Follow-up Date</label>
            <input type="date" name="followup_date" class="form-control" value="{{ old('followup_date') }}"/>
            <div class="form-hint">Leave blank if no follow-up is needed. A reminder is sent the day before and on the day.</div>
          </div>
        </div>
      </div>
    </details>

    {{-- ── 4 · Additional details ────────────────────────────────────── --}}
    <details class="card opt-card">
      <summary class="card-header">
        <div class="section-badge">4</div>
        <div class="card-head-text">
          <div class="card-title">Additional Details</div>
          <div class="card-sub">Profile and contact — optional</div>
        </div>
        <i class="ti ti-chevron-down opt-chev"></i>
      </summary>
      <div class="card-body">
        <div class="form-grid">

          <div class="form-group">
            <label class="form-label">Type of Guest</label>
            <input type="text" name="industry" class="form-control" list="industry-opts"
              value="{{ old('industry') }}" placeholder="e.g. Owner, Investor, Vendor..."/>
            <datalist id="industry-opts">
              <option value="Owner"/><option value="Employee"/>
              <option value="Director"/><option value="Partner"/>
              <option value="Investor"/><option value="Vendor"/>
              <option value="Freelancer"/><option value="Consultant"/>
            </datalist>
            <div class="form-hint">How they relate to the business — not their job title.</div>
          </div>

          <div class="form-group">
            <label class="form-label">Referred By</label>
            <input type="text" name="referral" class="form-control" value="{{ old('referral') }}" placeholder="Name or channel"/>
          </div>

          <div class="form-group">
            <label class="form-label">Age</label>
            <input type="number" name="age" class="form-control" value="{{ old('age') }}" placeholder="e.g. 34" min="1" max="120"/>
          </div>

          <div class="form-group">
            <label class="form-label">Gender</label>
            <div class="gender-picker">
              @foreach(['Male','Female','Other'] as $g)
                <div class="gender-opt {{ old('gender') === $g ? 'sel' : '' }}"
                  data-val="{{ $g }}" onclick="pickGender(this)">{{ $g }}</div>
              @endforeach
            </div>
            <input type="hidden" name="gender" id="genderInput" value="{{ old('gender') }}"/>
          </div>

          <div class="form-group">
            <label class="form-label">Email</label>
            <input type="email" name="client_email" class="form-control @error('client_email') is-invalid @enderror"
              value="{{ old('client_email') }}" placeholder="guest@example.com"/>
            @error('client_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <div class="form-group">
            <label class="form-label">Address</label>
            <input type="text" name="address" class="form-control" value="{{ old('address') }}" placeholder="Street, city, country"/>
          </div>

        </div>
      </div>
    </details>

    <div class="form-actions is-sticky">
      <button type="submit" class="btn btn-primary btn-lg"><i class="ti ti-check"></i> Save Entry</button>
      <a href="{{ route('clients.index') }}" class="btn btn-secondary btn-lg">Cancel</a>
    </div>

  </form>
</div>

<style>
  /* Optional sections collapse, so the required path stays short. */
  .opt-card > summary{cursor:pointer;list-style:none;user-select:none;}
  .opt-card > summary::-webkit-details-marker{display:none;}
  .opt-card > summary:hover{background:var(--surface-2);}
  .opt-chev{margin-left:auto;font-size:var(--ic-md);color:var(--ink-4);transition:transform var(--t);}
  .opt-card[open] .opt-chev{transform:rotate(180deg);}
  .opt-card[open] > summary{border-bottom:1px solid var(--border-light);}

  /* Shares the shape used for the visit date on the guest record. */
  .autoset{display:flex;align-items:center;gap:var(--s-2);padding:9px 11px;
           border:1.5px solid var(--border);border-radius:var(--r-sm);background:var(--surface-2);}
  .autoset > .ti{font-size:var(--ic-lg);color:var(--brand);flex-shrink:0;}
  .autoset-body{flex:1;min-width:0;}
  .autoset-now{font-size:var(--fs-md);font-weight:700;color:var(--ink);font-variant-numeric:tabular-nums;
               white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
  .autoset-sub{font-size:var(--fs-xs);color:var(--ink-3);margin-top:1px;}
  .autoset-btn{flex-shrink:0;background:none;border:1px solid var(--border);border-radius:var(--r-sm);
               padding:var(--s-1) 9px;font-family:inherit;font-size:var(--fs-sm);font-weight:600;
               color:var(--ink-2);cursor:pointer;transition:all var(--t);}
  .autoset-btn:hover{background:var(--surface);border-color:var(--brand);color:var(--brand);}

  /* Screening result. Built on .list-row so it matches the Watchlist and
     Duplicates screens, with a warning skin over the top. */
  .dupe-card{border:1.5px solid var(--warning-border);border-radius:var(--r-sm);background:var(--warning-tint);overflow:hidden;}
  .dupe-head{display:flex;align-items:center;gap:var(--s-2);padding:9px var(--s-3);font-size:var(--fs-md);
             font-weight:700;color:var(--warning);border-bottom:1px solid var(--warning-border);}
  .dupe-head .ti{font-size:var(--ic-lg);}
  .dupe-card .list-row{background:var(--surface);border-bottom-color:var(--warning-border);}
  .dupe-foot{padding:var(--s-2) var(--s-3);font-size:var(--fs-sm);color:var(--warning-ink);}

  /* Watchlist match — deliberately impossible to miss. */
  .dupe-card.is-flagged{border-color:var(--danger);background:var(--danger-bg);}
  .dupe-card.is-flagged .dupe-head{color:var(--danger);border-bottom-color:var(--danger-border);}
  .dupe-card.is-flagged .list-row{border-bottom-color:var(--danger-border);}
  .dupe-card .list-row.is-flagged{background:var(--danger-tint);}
  .flag-chip{display:inline-block;background:var(--danger);color:var(--surface);font-size:var(--fs-2xs);
             font-weight:700;letter-spacing:.06em;padding:2px 6px;border-radius:3px;vertical-align:middle;}
  .flag-why{font-size:var(--fs-sm);color:var(--danger);margin-top:3px;}

  @media(max-width:400px){
    .autoset-now{font-size:var(--fs-sm);}
  }
</style>

<script>
function pickGender(el) {
  document.querySelectorAll('.gender-opt').forEach(o => o.classList.remove('sel'));
  el.classList.add('sel');
  document.getElementById('genderInput').value = el.dataset.val;
}
document.addEventListener('DOMContentLoaded', () => {
  document.querySelector('.form-control')?.focus();
});

/* ── Live check-in clock ─────────────────────────────────────────────
   Anchored to the server's clock at page load and ticked forward from
   there, so it never drifts to whatever the front-desk PC thinks the
   time is. Purely a display — the value saved is stamped server-side. */
(function () {
    const serverEpoch = {{ now()->timestamp }} * 1000;
    const loadedAt    = Date.now();
    const clockEl     = document.getElementById('liveClock');
    const MONTHS      = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

    function currentServerTime() {
        return new Date(serverEpoch + (Date.now() - loadedAt));
    }

    function pad(n) { return String(n).padStart(2, '0'); }

    function tick() {
        if (!clockEl) return;
        const t   = currentServerTime();
        let   h   = t.getHours();
        const ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        clockEl.textContent =
            `${pad(t.getDate())} ${MONTHS[t.getMonth()]} ${t.getFullYear()}, ` +
            `${pad(h)}:${pad(t.getMinutes())}:${pad(t.getSeconds())} ${ampm}`;
    }

    tick();
    setInterval(tick, 1000);

    window.setManualTime = function (on) {
        const input = document.getElementById('intakeAt');
        document.getElementById('autoTimeBox').hidden   = on;
        document.getElementById('manualTimeBox').hidden = !on;
        input.disabled = !on;

        if (on) {
            const t = currentServerTime();
            input.value = `${t.getFullYear()}-${pad(t.getMonth() + 1)}-${pad(t.getDate())}` +
                          `T${pad(t.getHours())}:${pad(t.getMinutes())}`;
            input.focus();
        }
    };
})();

/* ── Already-on-file / watchlist check ───────────────────────────────
   The biggest source of bad data is the same guest being entered again
   on every visit, which splits their history. As soon as a known number
   is typed we surface who it is — and whether they are flagged — with a
   one-click way to log an arrival against the existing record. */
(function () {
    const LOOKUP = @json(route('clients.lookup'));
    const input  = document.getElementById('phoneInput');
    const box    = document.getElementById('dupeBox');
    const list   = document.getElementById('dupeList');
    const title  = document.getElementById('dupeTitle');
    const card   = box.querySelector('.dupe-card');
    const csrf   = document.querySelector('meta[name="csrf-token"]').content;
    let timer;

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, c =>
            ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
    }

    function render(matches) {
        if (!matches.length) { box.hidden = true; return; }

        const anyFlagged = matches.some(m => m.flagged);
        card.classList.toggle('is-flagged', anyFlagged);
        title.textContent = anyFlagged
            ? 'Warning — this guest is on the watchlist'
            : 'This number is already on file';

        list.innerHTML = matches.map(m => `
            <div class="list-row is-center${m.flagged ? ' is-flagged' : ''}">
              <div class="list-row-main">
                <div class="list-row-title">
                  ${esc(m.name)}
                  ${m.flagged ? `<span class="flag-chip">${m.flag_status === 'confirmed' ? 'ON WATCHLIST' : 'FLAGGED'}</span>` : ''}
                </div>
                <div class="list-row-meta">
                  ${m.visits} visit${m.visits === 1 ? '' : 's'}${m.last_visit ? ' · last ' + esc(m.last_visit) : ''}
                  ${m.organization ? ' · ' + esc(m.organization) : ''}
                </div>
                ${m.flagged && m.flag_reason ? `<div class="flag-why"><strong>Reason:</strong> ${esc(m.flag_reason)}</div>` : ''}
              </div>
              <div class="list-row-actions">
                <a href="${m.url}" class="btn btn-secondary btn-sm">Open</a>
                <form method="POST" action="${m.arrive_url}" class="inline-form">
                  <input type="hidden" name="_token" value="${csrf}">
                  <button type="submit" class="btn btn-primary btn-sm">
                    <i class="ti ti-door-enter"></i> Arriving now
                  </button>
                </form>
              </div>
            </div>`).join('');

        box.hidden = false;
    }

    input.addEventListener('input', function () {
        const digits = this.value.replace(/\D+/g, '');
        clearTimeout(timer);

        if (digits.length < 6) { box.hidden = true; return; }

        timer = setTimeout(async () => {
            try {
                const res = await fetch(`${LOOKUP}?phone=${encodeURIComponent(this.value)}`,
                    { headers: { 'Accept': 'application/json' } });
                render(res.ok ? await res.json() : []);
            } catch (e) {
                box.hidden = true;
            }
        }, 250);
    });
})();
</script>
@endsection
