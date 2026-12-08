@extends('layouts.app')

@section('title', 'Edit — ' . $client->name)
@section('topbar-title', 'Edit Record')
@section('topbar-sub', $client->name)

@section('topbar-actions')
  <a href="{{ route('clients.show', $client) }}" class="btn btn-secondary btn-sm">
    <i class="ti ti-arrow-left"></i> Back
  </a>
@endsection

@section('content')
<div class="page-form">
  <form method="POST" action="{{ route('clients.update', $client) }}" class="stack">
    @csrf @method('PUT')

    {{-- Section order matches the New Entry form so the two screens read the
         same way. Nothing is collapsed here — when you are correcting a
         record you may need any field. --}}

    {{-- ── 1 · Who is here ───────────────────────────────────────────── --}}
    <div class="card">
      <div class="card-header">
        <div class="section-badge">1</div>
        <div class="card-head-text">
          <div class="card-title">Demographics &amp; Contact Information</div>
          <div class="card-sub">Guest identity and check-in</div>
        </div>
      </div>
      <div class="card-body">
        <div class="form-grid">

          <div class="form-group col-span-2">
            <label class="form-label">Client / Company Name <span class="req">*</span></label>
            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
              value="{{ old('name', $client->name) }}"/>
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <div class="form-group">
            <label class="form-label">Phone Number</label>
            <input type="tel" name="phone" id="phoneInput" class="form-control"
                   value="{{ old('phone', $client->phone) }}" placeholder="+880 17 0000 0000"/>
          </div>

          <div class="form-group">
            <label class="form-label">Guest Name <span class="form-hint">(the person here)</span></label>
            <input type="text" name="contact" class="form-control" value="{{ old('contact', $client->contact) }}"/>
          </div>

          <div class="form-group">
            <label class="form-label">Designation</label>
            <input type="text" name="designation" class="form-control" list="designation-opts"
                   value="{{ old('designation', $client->designation) }}" placeholder="e.g. Managing Director"/>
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
            <input type="datetime-local" name="intake_at" class="form-control"
              value="{{ old('intake_at', $client->intake_at->format('Y-m-d\TH:i')) }}"/>
            <div class="form-hint">Changing this moves their first visit too.</div>
          </div>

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
            <x-host-picker :value="old('visiting_person', $client->visiting_person)"
                           :id-value="old('host_id', $client->host_id)" />
            <div class="form-hint">Type a few letters — matching staff appear instantly</div>
          </div>

          <div class="form-group">
            <label class="form-label">Organization / Department</label>
            <input type="text" name="organization" class="form-control" list="org-opts"
              value="{{ old('organization', $client->organization) }}" placeholder="Select or type..."/>
            <datalist id="org-opts">
              @foreach(config('guestcrm.organizations') as $org)
                <option value="{{ $org }}"/>
              @endforeach
            </datalist>
          </div>

          <div class="form-group col-span-2">
            <label class="form-label">Meeting Purpose</label>
            <input type="text" name="meeting_purpose" class="form-control"
              value="{{ old('meeting_purpose', $client->meeting_purpose) }}"/>
          </div>

        </div>
      </div>
    </div>

    {{-- ── 3 · Meeting outcome ───────────────────────────────────────── --}}
    <div class="card">
      <div class="card-header">
        <div class="section-badge">3</div>
        <div class="card-head-text">
          <div class="card-title">Meeting Outcome</div>
          <div class="card-sub">Notes, next steps and follow-up</div>
        </div>
      </div>
      <div class="card-body">
        <div class="form-grid">
          <div class="form-group col-span-2">
            <label class="form-label">Meeting Notes / Highlights</label>
            <textarea name="meeting_notes" class="form-control">{{ old('meeting_notes', $client->meeting_notes) }}</textarea>
          </div>
          <div class="form-group col-span-2">
            <label class="form-label">Next Step After Meeting</label>
            <textarea name="next_step" class="form-control">{{ old('next_step', $client->next_step) }}</textarea>
          </div>
          <div class="form-group">
            <label class="form-label">Follow-up Date</label>
            <input type="date" name="followup_date" class="form-control"
              value="{{ old('followup_date', $client->followup_date?->format('Y-m-d')) }}"/>
            <div class="form-hint">Leave blank if no follow-up needed</div>
          </div>
        </div>
      </div>
    </div>

    {{-- ── 4 · Additional details ────────────────────────────────────── --}}
    <div class="card">
      <div class="card-header">
        <div class="section-badge">4</div>
        <div class="card-head-text">
          <div class="card-title">Additional Details</div>
          <div class="card-sub">Profile and contact — optional</div>
        </div>
      </div>
      <div class="card-body">
        <div class="form-grid">

          <div class="form-group">
            <label class="form-label">Type of Guest</label>
            <input type="text" name="industry" class="form-control" list="industry-opts"
              value="{{ old('industry', $client->industry) }}" placeholder="e.g. Owner, Investor, Vendor..."/>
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
            <input type="text" name="referral" class="form-control" value="{{ old('referral', $client->referral) }}"/>
          </div>

          <div class="form-group">
            <label class="form-label">Age</label>
            <input type="number" name="age" class="form-control" value="{{ old('age', $client->age) }}" min="1" max="120"/>
          </div>

          <div class="form-group">
            <label class="form-label">Gender</label>
            <div class="gender-picker">
              @foreach(['Male','Female','Other'] as $g)
                <div class="gender-opt {{ old('gender', $client->gender) === $g ? 'sel' : '' }}"
                  data-val="{{ $g }}" onclick="pickGender(this)">{{ $g }}</div>
              @endforeach
            </div>
            <input type="hidden" name="gender" id="genderInput" value="{{ old('gender', $client->gender) }}"/>
          </div>

          <div class="form-group">
            <label class="form-label">Email</label>
            <input type="email" name="client_email" class="form-control @error('client_email') is-invalid @enderror"
              value="{{ old('client_email', $client->client_email) }}"/>
            @error('client_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <div class="form-group">
            <label class="form-label">Address</label>
            <input type="text" name="address" class="form-control" value="{{ old('address', $client->address) }}"/>
          </div>

        </div>
      </div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary btn-lg"><i class="ti ti-check"></i> Update Record</button>
      <a href="{{ route('clients.show', $client) }}" class="btn btn-secondary btn-lg">Cancel</a>
    </div>

  </form>
</div>

<script>
function pickGender(el) {
  document.querySelectorAll('.gender-opt').forEach(o => o.classList.remove('sel'));
  el.classList.add('sel');
  document.getElementById('genderInput').value = el.dataset.val;
}

document.addEventListener('DOMContentLoaded', () => {
  document.querySelector('.form-control')?.focus();
});
</script>
@endsection
