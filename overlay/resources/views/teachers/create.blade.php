@extends('layout')
@section('title', 'New Staff Member')
@section('content')
<a class="back-link" href="{{ route('teachers.index') }}">&larr; Staff</a>
<div class="page-head">
  <div>
    <h1>New Staff Member</h1>
    <p class="page-head-sub">Add Headmaster, Assistant Teacher (with specialist subject &amp; class teacher section), Peon, Accountant, or any custom staff role.</p>
  </div>
  @can('staff.manage')
    <div class="page-actions" style="display:flex;gap:.45rem;flex-wrap:wrap">
      <a class="btn sec sm" href="{{ route('access.index') }}#principal-creator">+ Create Principal / Director</a>
      <a class="btn sec sm" href="{{ route('access.index') }}#super-admin-creator">+ Create Super Admin</a>
    </div>
  @endcan
</div>

@if ($canAppointHead)
  <details class="apple-disclosure" style="margin-bottom:1rem">
    <summary>+ Need another role? Create a New Staff Role first</summary>
    <form method="post" action="{{ route('teachers.roles.store') }}" class="row" style="margin-top:.65rem">
      @csrf
      <div style="flex:1.2"><label>Role Title *</label><input name="display_label" required placeholder="e.g. Peon / Librarian / Security Guard" style="width:100%"></div>
      <div style="flex:2"><label>Description (optional)</label><input name="subtitle" placeholder="e.g. General support staff" style="width:100%"></div>
      <div class="fit"><button type="submit" class="sec">Create Role</button></div>
    </form>
  </details>
@endif

@include('teachers._form')
@endsection
