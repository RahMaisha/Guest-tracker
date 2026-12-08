@extends('layouts.app')

@section('title', 'Add Staff')
@section('topbar-title', 'Add Staff')
@section('topbar-sub', 'Staff list')

@section('topbar-actions')
  <a href="{{ route('admin.employees.index') }}" class="btn btn-secondary btn-sm">
    <i class="ti ti-arrow-left"></i> Back
  </a>
@endsection

@section('content')
<div class="page-form stack">
  <form method="POST" action="{{ route('admin.employees.store') }}">
    @csrf
    @include('admin.employees._form')
    <div class="form-actions">
      <button type="submit" class="btn btn-primary btn-lg"><i class="ti ti-check"></i> Add Staff</button>
      <a href="{{ route('admin.employees.index') }}" class="btn btn-secondary btn-lg">Cancel</a>
    </div>
  </form>
</div>
@endsection
