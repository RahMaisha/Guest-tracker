@props([
    'cards',
    'selected' => null,
    'label'    => 'ID Card',
])

{{-- Badge handover, taken on the same form as the guest's details so the
     front desk isn't sent to the ID Cards board as a second step. Optional —
     not every guest is given one. --}}
<div class="form-group col-span-2">
    <label class="form-label">
        {{ $label }}
        <span class="form-hint">(optional)</span>
    </label>

    @if($cards->isEmpty())
        <div class="cardpick-empty">
            <i class="ti ti-id-off"></i>
            <span>
                No badges available —
                @if(\App\Models\IdCard::count() === 0)
                    <a href="{{ route('id-cards.create') }}">register your cards</a> first.
                @else
                    they're all out. <a href="{{ route('id-cards.index', ['status' => 'out']) }}">See who has them</a>.
                @endif
            </span>
        </div>
    @else
        {{-- Grouped by series so the desk can see which stock it is dipping
             into. Nothing is restricted — if the right series has run out, a
             badge from the other one still gets the guest moving, and the
             board records which was handed over. --}}
        @php $series = $cards->groupBy('category'); @endphp
        <select name="id_card_id" class="form-control">
            <option value="">No card given</option>
            @if($series->count() > 1)
                @foreach($series as $seriesKey => $seriesCards)
                    <optgroup label="{{ \App\Models\IdCard::CATEGORIES[$seriesKey] ?? 'Visitor' }} badges">
                        @foreach($seriesCards as $card)
                            <option value="{{ $card->id }}" {{ (string) $selected === (string) $card->id ? 'selected' : '' }}>
                                Card {{ $card->card_number }}
                            </option>
                        @endforeach
                    </optgroup>
                @endforeach
            @else
                @foreach($cards as $card)
                    <option value="{{ $card->id }}" {{ (string) $selected === (string) $card->id ? 'selected' : '' }}>
                        Card {{ $card->card_number }}
                    </option>
                @endforeach
            @endif
        </select>
        <div class="form-hint">
            {{ $cards->count() }} available. Returned from the
            <a href="{{ route('id-cards.index') }}">ID Cards</a> board.
        </div>
    @endif
</div>

@once
  @push('styles')
  <style>
    .cardpick-empty{display:flex;align-items:center;gap:var(--s-2);padding:9px 11px;border:1.5px dashed var(--border);
                    border-radius:var(--r-sm);background:var(--surface-2);font-size:var(--fs-sm);color:var(--ink-3);}
    .cardpick-empty .ti{font-size:var(--ic-md);color:var(--ink-4);flex-shrink:0;}
    .cardpick-empty a{color:var(--brand);}
  </style>
  @endpush
@endonce
