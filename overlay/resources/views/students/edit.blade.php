@extends('layout')
@section('title', 'Edit ' . $student->name)
@section('content')
<a class="back-link" href="{{ route('students.show', $student->uid) }}">&larr; Back to {{ $student->name }} ({{ $student->uid }})</a>
<div class="page-head">
  <div>
    <h1>{{ $student->registration_status === 'draft' ? 'Complete Student Registration Draft' : 'Edit Student Information' }}</h1>
    <p class="page-head-sub">
      Permanent ID: <span class="uid">{{ $student->uid }}</span> &middot;
      Registration Status: <span class="tag">{{ $student->registrationStatusLabel() }}</span>
    </p>
  </div>
</div>

@include('students._form')
@endsection
