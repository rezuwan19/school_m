@extends('layout')
@section('title', 'Teacher Leaves')
@section('content')
<div class="page-head">
  <div>
    <h1>Teacher Leaves</h1>
    <p class="page-head-sub">Record approved teacher leaves. Creating or removing a leave automatically syncs attendance unless a manual override is active.</p>
  </div>
</div>

@include('biometric._subnav')

<div class="card" style="margin-bottom:1rem">
  <div class="card-header">
    <h2>Record Approved Leave</h2>
  </div>
  <form method="post" action="{{ route('admin.attendance.leaves.store') }}" class="row">
    @csrf
    <div>
      <label for="leave_teacher">Teacher *</label>
      <select id="leave_teacher" name="teacher_id" required style="width:100%">
        <option value="">Select Teacher...</option>
        @foreach ($teachers as $t)
          <option value="{{ $t->id }}" @selected(old('teacher_id') == $t->id)>{{ $t->user->name ?? $t->employee_no }} ({{ $t->employee_no }})</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="leave_date">Leave Date *</label>
      <input id="leave_date" type="date" name="leave_date" value="{{ old('leave_date', date('Y-m-d')) }}" required style="width:100%">
    </div>
    <div>
      <label for="leave_type">Leave Type *</label>
      <select id="leave_type" name="leave_type" required style="width:100%">
        @foreach ($leaveTypes as $k => $label)
          <option value="{{ $k }}" @selected(old('leave_type', 'casual') === $k)>{{ $label }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="leave_reason">Reason</label>
      <input id="leave_reason" name="reason" value="{{ old('reason') }}" placeholder="Optional note" style="width:100%">
    </div>
    <div class="fit" style="align-self:end">
      <button type="submit">+ Save Leave</button>
    </div>
  </form>
</div>

<div class="card">
  <div class="card-header">
    <h2>Recorded Leaves</h2>
    <form method="get" action="{{ route('admin.attendance.leaves.index') }}" class="row" style="gap:.4rem;margin:0">
      <select name="teacher_id" style="padding:.25rem .45rem;font-size:.82rem">
        <option value="">All Teachers</option>
        @foreach ($teachers as $t)
          <option value="{{ $t->id }}" @selected(($filters['teacher_id'] ?? '') == $t->id)>{{ $t->user->name ?? $t->employee_no }}</option>
        @endforeach
      </select>
      <input type="month" name="month" value="{{ $filters['month'] ?? '' }}" style="padding:.25rem .45rem;font-size:.82rem">
      <button type="submit" class="sec sm">Filter</button>
    </form>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Teacher</th>
          <th>Type</th>
          <th>Reason</th>
          <th>Approved By</th>
          <th style="text-align:right">Actions</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($leaves as $lv)
          <tr>
            <td class="num"><strong>{{ $lv->leave_date?->toDateString() }}</strong></td>
            <td>{{ $lv->teacher->user->name ?? '-' }} <span class="mute">({{ $lv->teacher->employee_no ?? '' }})</span></td>
            <td><span class="tag warn">{{ $leaveTypes[$lv->leave_type] ?? ucfirst($lv->leave_type) }}</span></td>
            <td>{{ $lv->reason ?? '-' }}</td>
            <td class="mute" style="font-size:.82rem">{{ $lv->approver->name ?? '-' }}</td>
            <td style="text-align:right">
              <form method="post" action="{{ route('admin.attendance.leaves.destroy', $lv->id) }}" class="inline">
                @csrf @method('DELETE')
                <button type="submit" class="bad-soft sm">Delete</button>
              </form>
            </td>
          </tr>
        @empty
          <tr><td colspan="6" class="mute">No leave records found.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @if ($leaves->hasPages())
    <div style="margin-top:.75rem">{{ $leaves->links() }}</div>
  @endif
</div>
@endsection
