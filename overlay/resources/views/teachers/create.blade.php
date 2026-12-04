@extends('layout')
@section('title', 'New teacher')
@section('content')
<a class="back-link" href="{{ route('teachers.index') }}">&larr; Teachers</a>
<div class="page-head">
  <div>
    <h1>New teacher</h1>
    <p class="page-head-sub">The teacher gets a permanent ID (for example T0000042) and can log in with this email and password.</p>
  </div>
</div>

@include('teachers._form')
@endsection
