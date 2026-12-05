@extends('layout')
@section('title', 'Edit ' . ($teacher->user->name ?? 'Staff'))
@section('content')
<a class="back-link" href="{{ route('teachers.show', $teacher->uid) }}">&larr; Back to {{ $teacher->user->name ?? $teacher->uid }}</a>
<div class="page-head">
  <div>
    <h1>Edit Staff Information</h1>
    <p class="page-head-sub">Permanent ID: <span class="uid">{{ $teacher->uid }}</span> &middot; Employee No: <strong class="num">{{ $teacher->employee_no }}</strong></p>
  </div>
</div>

@include('teachers._form')
@endsection
