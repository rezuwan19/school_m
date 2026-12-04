@extends('layout')
@section('title', 'New student registration')
@section('content')
<a class="back-link" href="{{ route('students.index') }}">&larr; Students</a>
<div class="page-head">
  <div>
    <h1>New student registration</h1>
    <p class="page-head-sub">When you save, the student receives a permanent unique ID (for example S0000123). Active field rules are loaded for Academic Year <strong>{{ $selectedYear?->name ?? '-' }}</strong>.</p>
  </div>
  @if (auth()->user()?->hasAnyRole(['super_admin', 'principal']) || auth()->user()?->can('management.settings'))
    <div class="page-actions">
      <a class="btn sec sm" href="{{ route('students.field_config', ['year_id' => $selectedYear?->id]) }}">Configure {{ $selectedYear?->name }} fields</a>
    </div>
  @endif
</div>

@include('students._form')
@endsection
