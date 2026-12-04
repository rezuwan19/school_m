@extends('layout')
@section('title', 'Teacher')
@section('content')
<a class="back-link" href="{{ route('scan') }}">&larr; Next scan</a>
@php($photoDoc = $teacher->photoDocument())
<div class="card">
  <div style="display:flex;align-items:center;gap:.85rem;margin-bottom:.65rem">
    @if ($photoDoc)
      <img src="{{ route('teachers.documents.show', [$teacher->uid, $photoDoc->id]) }}" alt="{{ $teacher->user->name ?? '' }}" style="width:62px;height:62px;border-radius:14px;object-fit:cover;border:1px solid var(--border)">
    @else
      <div class="user-avatar" style="width:58px;height:58px;border-radius:14px;font-size:1.35rem">{{ mb_strtoupper(mb_substr($teacher->user->name ?? 'T', 0, 1)) }}</div>
    @endif
    <div>
      <div class="uid">{{ $teacher->uid }}</div>
      <h1 style="margin:.35rem 0 .25rem">{{ $teacher->user->name ?? '-' }}</h1>
      <div style="display:flex;flex-wrap:wrap;gap:.4rem">
        <span class="tag {{ $teacher->status === 'active' ? 'ok' : 'bad' }}">{{ $teacher->status }}</span>
        <span class="tag">{{ $teacher->designation ?? 'Teacher' }}</span>
      </div>
    </div>
  </div>
  @if ($full)
    <p class="mute num">Employee no.: {{ $teacher->employee_no }} &middot; Phone: {{ $teacher->phone ?? '-' }} &middot; Joined: {{ $teacher->joined_on?->toDateString() ?? '-' }}</p>
    <a class="btn sec sm" href="{{ route('teachers.show', $teacher->uid) }}">Details</a>
  @endif
</div>
@endsection
