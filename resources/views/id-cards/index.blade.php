@extends('layouts.app')

@section('title', 'ID Cards')
@section('topbar-title', 'ID Cards')
@section('topbar-sub', $outCount . ' out · ' . $availableCount . ' available')

@section('topbar-actions')
  <a href="{{ route('id-cards.create') }}" class="btn btn-primary btn-sm">
    <i class="ti ti-plus"></i> <span class="btn-text">Register Cards</span>
  </a>
@endsection

@section('content')

  {{-- Cards out from a previous day — the chase list. --}}
  @if($overdue->count())
    <div class="card is-warning overdue-card">
      <div class="card-header is-warning">
        <i class="ti ti-alert-triangle"></i>
        <span class="card-title">
          Not returned from an earlier day
          <span class="badge badge-orange">{{ $overdue->count() }}</span>
        </span>
      </div>
      <div class="card-body is-flush">
        @foreach($overdue as $issue)
          <div class="list-row is-center">
            <div class="mono-chip">{{ $issue->idCard->card_number }}</div>
            <div class="list-row-main">
              <div class="list-row-title">{{ $issue->holderName() }}</div>
              <div class="list-row-meta">
                Taken {{ $issue->issued_at->format('d M, h:i A') }} · out {{ $issue->heldForHumans() }}
              </div>
            </div>
            <div class="list-row-actions">
              <form method="POST" action="{{ route('id-cards.return', $issue) }}">
                @csrf @method('PATCH')
                <button type="submit" class="btn btn-success btn-sm"><i class="ti ti-check"></i> Returned</button>
              </form>
            </div>
          </div>
        @endforeach
      </div>
    </div>
  @endif

  {{-- Stock per series, shown only once a second series actually exists.
       With visitor badges alone this is one number and a tile per series would
       just be noise. --}}
  @if($multiSeries)
  <div class="series-stock">
    @foreach($stock as $key => $s)
      @continue(! $s['total'])
      <a href="{{ route('id-cards.index', ['category' => $key]) }}"
         class="series-tile {{ $category === $key ? 'is-active' : '' }} {{ $s['total'] && ! $s['available'] ? 'is-empty' : '' }}">
        <div class="series-name">{{ $s['label'] }} badges</div>
        <div class="series-figure">
          <strong>{{ $s['available'] }}</strong> available
        </div>
        <div class="series-meta">
          {{ $s['out'] }} out · {{ $s['total'] }} registered
          @if($s['lost']) · {{ $s['lost'] }} lost @endif
        </div>
        @if($s['total'] && ! $s['available'])
          <div class="series-warn"><i class="ti ti-alert-triangle"></i> none left to hand out</div>
        @elseif(! $s['total'])
          <div class="series-meta">none registered yet</div>
        @endif
      </a>
    @endforeach
  </div>

  <div class="filter-bar">
    <a href="{{ route('id-cards.index', ['status' => $filter]) }}"
       class="filter-chip {{ $category === null ? 'active' : '' }}">All series</a>
    @foreach(\App\Models\IdCard::CATEGORIES as $key => $label)
      @continue(! $stock[$key]['total'])
      <a href="{{ route('id-cards.index', ['status' => $filter, 'category' => $key]) }}"
         class="filter-chip {{ $category === $key ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
  </div>
  @endif

  <div class="filter-bar">
    @foreach(['all'=>'All','out'=>'Out ('.$outCount.')','available'=>'Available ('.$availableCount.')','lost'=>'Lost ('.$lostCount.')'] as $key=>$label)
      <a href="{{ route('id-cards.index', ['status'=>$key, 'category'=>$category]) }}"
         class="filter-chip {{ $filter === $key ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
  </div>

  <div class="card">
    <div class="card-body is-flush">
      @forelse($cards as $card)
        <div class="list-row is-center">
          <div class="mono-chip {{ $card->isOut() ? 'is-out' : '' }} {{ $card->status !== \App\Models\IdCard::ACTIVE ? 'is-dead' : '' }} {{ $card->isInterviewBadge() ? 'is-interview' : '' }}">
            {{ $card->card_number }}
          </div>

          <div class="list-row-main">
            @if($multiSeries && $category === null)
              <span class="badge {{ $card->isInterviewBadge() ? 'badge-orange' : 'badge-gray' }} series-tag">
                {{ $card->categoryLabel() }}
              </span>
            @endif
            @if($card->isOut())
              <div class="list-row-title">{{ $card->currentIssue->holderName() }}</div>
              <div class="list-row-meta">
                Since {{ $card->currentIssue->issued_at->format('h:i A') }} · {{ $card->currentIssue->heldForHumans() }}
                @if($card->currentIssue->issuedBy) · given by {{ $card->currentIssue->issuedBy->name }}@endif
              </div>
            @elseif($card->status === \App\Models\IdCard::LOST)
              <div class="list-row-title is-danger">Lost</div>
              <div class="list-row-meta">Not in circulation</div>
            @elseif($card->status === \App\Models\IdCard::RETIRED)
              <div class="list-row-title is-muted">Retired</div>
            @else
              <div class="list-row-title is-available">Available</div>
              @if($card->notes)<div class="list-row-meta">{{ $card->notes }}</div>@endif
            @endif
          </div>

          <div class="list-row-actions">
            @if($card->isOut())
              {{-- The ✓ from the notes: one click when the guest hands it back. --}}
              <form method="POST" action="{{ route('id-cards.return', $card->currentIssue) }}">
                @csrf @method('PATCH')
                <button type="submit" class="btn btn-success btn-sm"><i class="ti ti-check"></i> Returned</button>
              </form>
              <form method="POST" action="{{ route('id-cards.status', $card) }}"
                    onsubmit="return confirm('Mark card {{ $card->card_number }} as lost?');">
                @csrf @method('PATCH')
                <input type="hidden" name="status" value="{{ \App\Models\IdCard::LOST }}">
                <button type="submit" class="btn btn-secondary btn-sm btn-icon" title="Mark lost">
                  <i class="ti ti-alert-circle"></i>
                </button>
              </form>
            @elseif($card->status !== \App\Models\IdCard::ACTIVE)
              <form method="POST" action="{{ route('id-cards.status', $card) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="status" value="{{ \App\Models\IdCard::ACTIVE }}">
                <button type="submit" class="btn btn-secondary btn-sm">Back in use</button>
              </form>
            @else
              <span class="badge badge-green">Ready</span>
            @endif

            @if(auth()->user()->isAdmin())
              <button type="button" class="btn btn-danger btn-sm btn-icon" title="Remove from inventory"
                      onclick="confirmDelete('{{ route('id-cards.destroy', $card) }}', 'card {{ $card->card_number }}')">
                <i class="ti ti-trash"></i>
              </button>
            @endif
          </div>
        </div>
      @empty
        <div class="empty-state">
          <i class="ti ti-id"></i>
          <h3>No cards here</h3>
          <p>
            @if($filter !== 'all')
              Nothing matches this filter.
            @else
              <a href="{{ route('id-cards.create') }}">Register your badges</a>
              to start tracking them.
            @endif
          </p>
        </div>
      @endforelse
    </div>
  </div>

  <div class="note note-footer">
    <i class="ti ti-info-circle"></i>
    <span>
      Guests are never held up over a badge. If one isn't handed back it just stays on this list with the name of whoever took it.
    </span>
  </div>

  <style>
    .overdue-card{margin-bottom:var(--s-3);}
    .list-row-title.is-danger{color:var(--danger);}
    .list-row-title.is-muted{color:var(--ink-3);}
    .list-row-title.is-available{color:var(--ink-3);font-weight:500;}

    /* Per-series stock, read at a glance before the queue builds up. */
    .series-stock{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
                  gap:var(--gutter);margin-bottom:var(--s-3);}
    .series-tile{display:block;text-decoration:none;background:var(--surface);
                 border:1px solid var(--border);border-left:4px solid var(--ink-4);
                 border-radius:var(--r-lg);padding:var(--s-3) var(--s-4);
                 box-shadow:var(--shadow-sm);transition:all var(--t);}
    .series-tile:hover{border-color:var(--brand);}
    .series-tile.is-active{border-left-color:var(--brand);background:var(--brand-pale);}
    .series-tile.is-empty{border-left-color:var(--danger);}
    .series-name{font-size:var(--fs-sm);color:var(--ink-3);font-weight:600;}
    .series-figure{font-size:var(--fs-lg);color:var(--ink);margin-top:2px;}
    .series-figure strong{font-size:var(--fs-3xl);font-weight:700;letter-spacing:-.5px;}
    .series-meta{font-size:var(--fs-xs);color:var(--ink-3);margin-top:2px;}
    .series-warn{font-size:var(--fs-xs);color:var(--danger);font-weight:600;margin-top:var(--s-1);}
    .series-tag{margin-bottom:2px;}
    .mono-chip.is-interview{border-style:dashed;}
  </style>

@endsection
