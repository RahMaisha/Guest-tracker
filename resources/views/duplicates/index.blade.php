@extends('layouts.app')

@section('title', 'Duplicate Guests')
@section('topbar-title', 'Duplicate Guests')
@section('topbar-sub', $groups->count() . ' to review')

@section('content')

  @if($groups->isEmpty())
    <div class="card">
      <div class="empty-state">
        <i class="ti ti-checks is-success"></i>
        <h3>No duplicates found</h3>
        <p>Every phone number on file belongs to one guest.</p>
      </div>
    </div>
  @else
    <div class="note note-warning">
      <i class="ti ti-info-circle"></i>
      <span>
      These records share a phone number. Pick the one to <strong>keep</strong>, tick the ones to fold into it,
      and merge. Visits move across and blank fields are filled in — nothing is overwritten.
      Merged records go to the Recycle Bin, not deleted.
      <br>
      <strong>Two people can share an office line</strong> — if these aren't the same person, leave them alone.
      </span>
    </div>

    @foreach($groups as $phoneIndex => $group)
      <form method="POST" action="{{ route('admin.duplicates.merge') }}" class="card dupe-group">
        @csrf
        <div class="card-header">
          <i class="ti ti-phone"></i>
          <span class="card-title mono">{{ $group->first()->phone ?: $phoneIndex }}</span>
          <span class="card-sub">{{ $group->count() }} records</span>
        </div>

        <div class="card-body is-flush">
          @foreach($group as $i => $c)
            <label class="list-row is-center is-hoverable dupe-line">
              <input type="radio" name="keep_id" value="{{ $c->id }}" {{ $i === 0 ? 'checked' : '' }}
                     onchange="syncGroup(this)"/>
              <input type="checkbox" name="merge_ids[]" value="{{ $c->id }}"
                     {{ $i === 0 ? 'disabled' : 'checked' }}/>

              <div class="list-row-main">
                <div class="list-row-title">
                  {{ $c->name }}
                  <span class="badge badge-gray">#{{ $c->id }}</span>
                  @if($c->visits_count)
                    <span class="badge badge-green">{{ $c->visits_count }} visit{{ $c->visits_count === 1 ? '' : 's' }}</span>
                  @endif
                </div>
                <div class="list-row-meta">
                  @if($c->designation){{ $c->designation }} · @endif
                  @if($c->organization){{ $c->organization }} · @endif
                  first seen {{ $c->intake_at->format('d M Y') }}
                  @if($c->visits_max_visit_date)
                    · last visit {{ \Carbon\Carbon::parse($c->visits_max_visit_date)->format('d M Y') }}
                  @endif
                </div>
                @if($c->contact || $c->client_email)
                  <div class="list-row-meta">
                    @if($c->contact){{ $c->contact }}@endif
                    @if($c->client_email) · {{ $c->client_email }}@endif
                  </div>
                @endif
              </div>

              <a href="{{ route('clients.show', $c) }}" class="btn btn-secondary btn-sm" onclick="event.stopPropagation();">
                <i class="ti ti-eye"></i> View
              </a>
            </label>
          @endforeach
        </div>

        <div class="dupe-actions">
          <span class="dupe-hint">
            <i class="ti ti-arrow-merge"></i>
            Radio = keep · Tick = fold in
          </span>
          <button type="submit" class="btn btn-primary btn-sm"
                  onclick="return confirm('Merge the ticked records into the one you kept?\n\nVisits move across. Merged records go to the Recycle Bin.');">
            <i class="ti ti-arrow-merge"></i> Merge
          </button>
        </div>
      </form>
    @endforeach
  @endif

  <style>
    .dupe-group{margin-bottom:var(--s-3);}
    .dupe-line{cursor:pointer;}
    .dupe-line input[type=radio],.dupe-line input[type=checkbox]{width:16px;height:16px;accent-color:var(--brand);cursor:pointer;flex-shrink:0;}
    .dupe-line input:disabled{opacity:.3;cursor:not-allowed;}
    .dupe-actions{display:flex;align-items:center;gap:var(--s-2);padding:var(--s-3) var(--s-4);border-top:1px solid var(--border-light);background:var(--surface-2);}
    .dupe-hint{font-size:var(--fs-sm);color:var(--ink-3);margin-right:auto;}
  </style>

  <script>
    // The record being kept can't also be one of the records folded in.
    function syncGroup(radio) {
      const form = radio.closest('form');
      form.querySelectorAll('.dupe-line').forEach(line => {
        const r = line.querySelector('input[type=radio]');
        const c = line.querySelector('input[type=checkbox]');
        c.disabled = r.checked;
        if (r.checked) c.checked = false;
      });
    }
  </script>

@endsection
