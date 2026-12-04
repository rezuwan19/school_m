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

<form method="post" action="{{ route('teachers.store') }}" class="card">@csrf
  <div class="row">
    <div><label>Name *</label><input name="name" value="{{ old('name') }}" required style="width:100%"></div>
    <div><label>Email *</label><input type="email" name="email" value="{{ old('email') }}" required style="width:100%"></div>
    <div><label>Initial password * (8+ characters)</label><input type="password" name="password" required style="width:100%"></div>
  </div>
  <div class="row" style="margin-top:.5rem">
    <div><label>Employee no. *</label><input name="employee_no" value="{{ old('employee_no') }}" required style="width:100%"></div>
    @if ($canAppointHead)
    <div>
      <label>Hierarchy role</label>
      <select name="role" style="width:100%">
        <option value="teacher" @selected(old('role') === 'teacher')>Teacher (Class / Subject)</option>
        <option value="head_teacher" @selected(old('role') === 'head_teacher')>Head Teacher (Headmaster)</option>
      </select>
    </div>
    @endif
    <div><label>Designation</label><input name="designation" value="{{ old('designation') }}" placeholder="e.g. Senior Teacher" style="width:100%"></div>
    <div><label>Phone</label><input name="phone" value="{{ old('phone') }}" style="width:100%"></div>
    <div><label>Joined on</label><input type="date" name="joined_on" value="{{ old('joined_on') }}" style="width:100%"></div>
  </div>
  <div style="margin-top:1.15rem"><button>Save</button></div>
</form>
@endsection
