@extends('layouts.app')

@section('title', 'Log a Candidate')
@section('topbar-title', 'Log a Candidate')
@section('topbar-sub', 'Interview')

@section('topbar-actions')
  <a href="{{ route('interviews.index') }}" class="btn btn-secondary btn-sm">
    <i class="ti ti-arrow-left"></i> Back
  </a>
@endsection

@section('content')
{{-- Deliberately short. A candidate at the desk needs a name, the role and
     who is seeing them — not the full guest intake form. --}}
<div class="page-form stack">

  <div class="note note-info">
    <i class="ti ti-info-circle"></i>
    <span>
      Only the <strong>name</strong> and <strong>role</strong> are needed. If the
      phone number is already on file the interview is added to that person's
      existing record instead of creating a second one.
    </span>
  </div>

  <form method="POST" action="{{ route('interviews.store') }}" class="stack">
    @csrf

    <div class="card">
      <div class="card-header">
        <div class="section-badge">1</div>
        <div class="card-head-text">
          <div class="card-title">Candidate</div>
          <div class="card-sub">Who has come in, and what for</div>
        </div>
      </div>
      <div class="card-body">
        <div class="form-grid">

          <div class="form-group col-span-2">
            <label class="form-label">Candidate Name <span class="req">*</span></label>
            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                   value="{{ old('name') }}" placeholder="Full name" autofocus/>
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <div class="form-group">
            <label class="form-label">Phone Number</label>
            <input type="tel" name="phone" class="form-control" value="{{ old('phone') }}"
                   placeholder="+880 17 0000 0000" autocomplete="off"/>
            <div class="form-hint">Used to match them if they come back for another round.</div>
          </div>

          <div class="form-group">
            <label class="form-label">Role Applied For <span class="req">*</span></label>
            <input type="text" name="interview_role" list="role-opts"
                   class="form-control @error('interview_role') is-invalid @enderror"
                   value="{{ old('interview_role') }}" placeholder="e.g. Sales Executive"/>
            <datalist id="role-opts">
              @foreach($roles as $r)
                <option value="{{ $r }}"/>
              @endforeach
            </datalist>
            @error('interview_role')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-hint">This is what the candidate counts are grouped by.</div>
          </div>

          <div class="form-group">
            <label class="form-label">Company <span class="form-hint">(optional)</span></label>
            <input type="text" name="organization" list="org-opts" class="form-control"
                   value="{{ old('organization') }}" placeholder="Select or type…"/>
            <datalist id="org-opts">
              @foreach(config('guestcrm.organizations') as $org)
                <option value="{{ $org }}"/>
              @endforeach
            </datalist>
            <div class="form-hint">Which group company the role is for — also searchable on the log below.</div>
          </div>

        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <div class="section-badge">2</div>
        <div class="card-head-text">
          <div class="card-title">Interview</div>
          <div class="card-sub">Who is seeing them, and when</div>
        </div>
      </div>
      <div class="card-body">
        <div class="form-grid">

          <div class="form-group">
            <label class="form-label">Interviewer</label>
            <x-host-picker :value="old('visiting_person')" :id-value="old('host_id')" />
            <div class="form-hint">Type a few letters — matching staff appear instantly</div>
          </div>

          <div class="form-group">
            <label class="form-label">Interview Date</label>
            <input type="date" name="visit_date" class="form-control"
                   value="{{ old('visit_date', now()->format('Y-m-d')) }}"/>
            <div class="form-hint">
              Today checks them in now. A later date books them in as expected.
            </div>
          </div>

          <x-card-picker :cards="$availableCards" :selected="old('id_card_id')" />

          <div class="form-group col-span-2">
            <label class="form-label">Notes <span class="form-hint">(optional)</span></label>
            <textarea name="meeting_notes" class="form-control"
                      placeholder="Anything worth keeping — agency, round number, who referred them">{{ old('meeting_notes') }}</textarea>
          </div>

        </div>
      </div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary btn-lg" id="logCandidateBtn">
        <i class="ti ti-check"></i> Log Candidate
      </button>
      <a href="{{ route('interviews.index') }}" class="btn btn-secondary btn-lg">Cancel</a>
    </div>

  </form>
</div>

<script>
    // First line of defence against a double click — the server has its own
    // guard too (name/phone + role + date), but this stops the second
    // request from ever being sent on a fast double click or a stuck spinner.
    document.querySelector('form[action="{{ route('interviews.store') }}"]')
        ?.addEventListener('submit', function () {
            const btn = document.getElementById('logCandidateBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="ti ti-loader-2"></i> Logging…';
        });
</script>
@endsection
