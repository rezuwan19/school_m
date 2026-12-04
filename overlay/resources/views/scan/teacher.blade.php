@extends('layout')
@section('title', 'Teacher')
@section('content')
<a class="back-link" href="{{ route('scan') }}">&larr; Next scan</a>
<div class="card">
  <div class="uid">{{ $teacher->uid }}</div>
  <h1 style="margin:.45rem 0 .4rem">{{ $teacher->user->name ?? '-' }}</h1>
  <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:.75rem">
    <span class="tag {{ $teacher->status === 'active' ? 'ok' : 'bad' }}">{{ $teacher->status }}</span>
    <span class="tag">{{ $teacher->designation ?? 'Teacher' }}</span>
  </div>
  @if ($full)
    <p class="mute num">Employee no.: {{ $teacher->employee_no }} &middot; Phone: {{ $teacher->phone ?? '-' }} &middot; Joined: {{ $teacher->joined_on?->toDateString() ?? '-' }}</p>
    <a class="btn sec sm" href="{{ route('teachers.show', $teacher->uid) }}">Details</a>
  @endif
</div>
@endsection
