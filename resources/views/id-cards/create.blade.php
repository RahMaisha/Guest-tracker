@extends('layouts.app')

@section('title', 'Register Cards')
@section('topbar-title', 'Register Cards')
@section('topbar-sub', 'ID cards')

@section('topbar-actions')
  <a href="{{ route('id-cards.index') }}" class="btn btn-secondary btn-sm">
    <i class="ti ti-arrow-left"></i> Back
  </a>
@endsection

@section('content')
<div class="page-slim">
  <form method="POST" action="{{ route('id-cards.store') }}" class="stack">
    @csrf

    <div class="card">
      <div class="card-body">
        <p class="lede">
          Enter your physical badges once. Give a single number, or a range to add a whole set in one go.
        </p>

        <div class="form-grid">
          <div class="form-group col-span-2">
            <label class="form-label">Badge series <span class="req">*</span></label>
            <select name="category" class="form-control @error('category') is-invalid @enderror">
              @foreach(\App\Models\IdCard::CATEGORIES as $key => $label)
                <option value="{{ $key }}" {{ old('category', \App\Models\IdCard::VISITOR) === $key ? 'selected' : '' }}>
                  {{ $label }} badges
                </option>
              @endforeach
            </select>
            @error('category')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-hint">
              Counted separately, so running low on one series is visible before
              someone is standing at the desk. Visitor badges are 1–30; keep
              interview badges in their own block (101 upwards) — numbers cannot
              repeat across series.
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Card number <span class="req">*</span></label>
            <input type="text" name="card_number" class="form-control @error('card_number') is-invalid @enderror"
                   value="{{ old('card_number') }}" placeholder="e.g. 001"/>
            @error('card_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <div class="form-group">
            <label class="form-label">Up to <span class="form-hint">(optional)</span></label>
            <input type="text" name="range_to" class="form-control" value="{{ old('range_to') }}" placeholder="e.g. 050"/>
            <div class="form-hint">Leave blank to add just one card.</div>
          </div>

          <div class="form-group col-span-2">
            <label class="form-label">Note <span class="form-hint">(optional)</span></label>
            <input type="text" name="notes" class="form-control" value="{{ old('notes') }}"
                   placeholder="e.g. Reception drawer, blue lanyards"/>
          </div>
        </div>

        <div class="note note-footer">
          <i class="ti ti-info-circle"></i>
          <span>
            Leading zeros are kept — <strong>001</strong> to <strong>050</strong> creates 001, 002 … 050.
            Numbers already registered are skipped rather than duplicated.
          </span>
        </div>
      </div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary btn-lg"><i class="ti ti-check"></i> Register</button>
      <a href="{{ route('id-cards.index') }}" class="btn btn-secondary btn-lg">Cancel</a>
    </div>
  </form>
</div>

<style>
  .lede{font-size:var(--fs-md);color:var(--ink-3);margin-bottom:var(--s-4);}
</style>
@endsection
