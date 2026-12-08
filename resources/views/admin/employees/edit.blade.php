@extends('layouts.app')

@section('title', 'Edit — ' . $employee->name)
@section('topbar-title', 'Edit Staff')
@section('topbar-sub', $employee->name)

@section('topbar-actions')
  <a href="{{ route('admin.employees.index') }}" class="btn btn-secondary btn-sm">
    <i class="ti ti-arrow-left"></i> Back
  </a>
@endsection

@section('content')
<div class="page-form stack">
  <form method="POST" action="{{ route('admin.employees.update', $employee) }}">
    @csrf @method('PUT')
    @include('admin.employees._form')
    <div class="form-actions">
      <button type="submit" class="btn btn-primary btn-lg"><i class="ti ti-check"></i> Save Changes</button>
      <a href="{{ route('admin.employees.index') }}" class="btn btn-secondary btn-lg">Cancel</a>
    </div>
  </form>
</div>
@endsection
