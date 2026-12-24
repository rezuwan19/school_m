@extends('layout')
@section('title', 'Attendance Shifts')
@section('content')
<div class="page-head">
  <div>
    <h1>Attendance Shifts</h1>
    <p class="page-head-sub">Configure teacher-specific and default school shifts. Leave any nullable rule blank to inherit from Default Shift / Global Settings.</p>
  </div>
</div>

@include('biometric._subnav')

<div class="card" style="margin-bottom:1rem">
  <div class="card-header">
    <h2>Create Attendance Shift</h2>
  </div>
  <form method="post" action="{{ route('admin.attendance.shifts.store') }}">
    @csrf
    <div class="row">
      <div>
        <label for="shift_name">Shift Name *</label>
        <input id="shift_name" name="name" value="{{ old('name') }}" placeholder="e.g. Morning Shift" required style="width:100%">
      </div>
      <div>
        <label for="shift_start">Start Time *</label>
        <input id="shift_start" type="time" name="start_time" value="{{ old('start_time', '08:00') }}" required style="width:100%">
      </div>
      <div>
        <label for="shift_end">End Time *</label>
        <input id="shift_end" type="time" name="end_time" value="{{ old('end_time', '14:00') }}" required style="width:100%">
      </div>
      <div>
        <label for="shift_late">Late Grace (min)</label>
        <input id="shift_late" type="number" min="0" name="late_after_minutes" value="{{ old('late_after_minutes') }}" placeholder="Inherits if blank" style="width:100%">
      </div>
      <div>
        <label for="shift_early">Early Leave Threshold (min)</label>
        <input id="shift_early" type="number" min="0" name="early_leave_threshold_minutes" value="{{ old('early_leave_threshold_minutes') }}" placeholder="Inherits if blank" style="width:100%">
      </div>
      <div>
        <label for="shift_cutoff">Absent Cutoff Time</label>
        <input id="shift_cutoff" type="time" name="absent_cutoff_time" value="{{ old('absent_cutoff_time') }}" style="width:100%">
      </div>
      <div>
        <label for="shift_min_p">Min Punches</label>
        <input id="shift_min_p" type="number" min="1" max="10" name="min_punches" value="{{ old('min_punches') }}" placeholder="Inherits if blank" style="width:100%">
      </div>
      <div>
        <label for="shift_half">Half-Day Threshold (min)</label>
        <input id="shift_half" type="number" min="0" name="half_day_minutes" value="{{ old('half_day_minutes') }}" placeholder="Inherits if blank" style="width:100%">
      </div>
      <div>
        <label for="shift_method">Calculation Method</label>
        <select id="shift_method" name="calculation_method" style="width:100%">
          <option value="">Inherits from Default Shift / Global Settings</option>
          @foreach ($methods as $mKey => $mLabel)
            <option value="{{ $mKey }}" @selected(old('calculation_method') === $mKey)>{{ $mLabel }}</option>
          @endforeach
        </select>
      </div>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:1rem;align-items:center;margin-top:.75rem">
      <label class="check-label"><input type="checkbox" name="is_default" value="1" @checked(old('is_default'))><span>Default School Shift</span></label>
      <label class="check-label"><input type="checkbox" name="is_active" value="1" checked><span>Active</span></label>
      <label class="check-label"><input type="checkbox" name="is_overnight" value="1" @checked(old('is_overnight'))><span>Overnight Shift</span></label>
      <button type="submit">+ Create Shift</button>
    </div>
  </form>
</div>

<div class="card" style="margin-bottom:1rem">
  <div class="card-header">
    <h2>Configured Shifts</h2>
    <span class="tag num">{{ $shifts->count() }} shift(s)</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Shift</th>
          <th>Hours</th>
          <th>Rule Overrides (Blank = Inherits Default / Global)</th>
          <th>Teachers</th>
          <th style="text-align:right">Actions</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($shifts as $s)
          <tr>
            <td>
              <strong>{{ $s->name }}</strong>
              @if ($s->is_default)<span class="tag ok" style="margin-left:.25rem">Default</span>@endif
              @if (! $s->is_active)<span class="tag bad" style="margin-left:.25rem">Inactive</span>@endif
            </td>
            <td class="num">{{ \App\Support\SchoolTime::fmt($s->start_time) }} &rarr; {{ \App\Support\SchoolTime::fmt($s->end_time) }}</td>
            <td style="font-size:.82rem">
              Late: <strong>{{ $s->late_after_minutes !== null ? $s->late_after_minutes . 'm' : 'Inherits' }}</strong> &middot;
              Early: <strong>{{ $s->early_leave_threshold_minutes !== null ? $s->early_leave_threshold_minutes . 'm' : 'Inherits' }}</strong> &middot;
              Cutoff: <strong>{{ $s->absent_cutoff_time ? \App\Support\SchoolTime::fmt($s->absent_cutoff_time) : 'Inherits' }}</strong> &middot;
              Min Punches: <strong>{{ $s->min_punches ?? 'Inherits' }}</strong> &middot;
              Half-Day: <strong>{{ $s->half_day_minutes !== null ? $s->half_day_minutes . 'm' : 'Inherits' }}</strong> &middot;
              Method: <strong>{{ $s->calculation_method ?? 'Inherits' }}</strong>
            </td>
            <td class="num">{{ $s->teachers_count }}</td>
            <td style="text-align:right">
              <details style="display:inline-block;text-align:left">
                <summary class="btn sec sm" style="list-style:none;cursor:pointer">Edit</summary>
                <form method="post" action="{{ route('admin.attendance.shifts.update', $s->id) }}" class="inset-panel" style="margin-top:.35rem;display:flex;flex-wrap:wrap;gap:.35rem">
                  @csrf @method('PUT')
                  <input name="name" value="{{ $s->name }}" required style="width:130px">
                  <input type="time" name="start_time" value="{{ $s->start_time }}" required>
                  <input type="time" name="end_time" value="{{ $s->end_time }}" required>
                  <input type="number" name="late_after_minutes" value="{{ $s->late_after_minutes }}" placeholder="Late min" style="width:85px">
                  <input type="number" name="early_leave_threshold_minutes" value="{{ $s->early_leave_threshold_minutes }}" placeholder="Early min" style="width:85px">
                  <label class="check-label"><input type="checkbox" name="is_default" value="1" @checked($s->is_default)><span>Default</span></label>
                  <label class="check-label"><input type="checkbox" name="is_active" value="1" @checked($s->is_active)><span>Active</span></label>
                  <button type="submit" class="sm">Save</button>
                </form>
              </details>
              <form method="post" action="{{ route('admin.attendance.shifts.destroy', $s->id) }}" class="inline">
                @csrf @method('DELETE')
                <button type="submit" class="bad-soft sm">Delete</button>
              </form>
            </td>
          </tr>
        @empty
          <tr><td colspan="5" class="mute">No shifts configured yet. Global Settings apply to all teachers.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h2>Assign Shifts to Teachers</h2>
  </div>
  <form method="post" action="{{ route('admin.attendance.shifts.assign') }}">
    @csrf
    <div class="row" style="margin-bottom:.75rem;align-items:end">
      <div>
        <label for="assign_shift">Target Shift</label>
        <select id="assign_shift" name="attendance_shift_id" style="width:100%">
          <option value="">Use Default School Shift / Global Settings</option>
          @foreach ($shifts as $s)
            <option value="{{ $s->id }}">{{ $s->name }} ({{ \App\Support\SchoolTime::fmt($s->start_time) }} - {{ \App\Support\SchoolTime::fmt($s->end_time) }})</option>
          @endforeach
        </select>
      </div>
      <div class="fit">
        <button type="submit">Assign Selected Teachers</button>
      </div>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th style="width:36px">Pick</th>
            <th>Employee No</th>
            <th>Teacher Name</th>
            <th>Current Shift</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($teachers as $t)
            <tr>
              <td><input type="checkbox" name="teacher_ids[]" value="{{ $t->id }}"></td>
              <td><span class="uid">{{ $t->employee_no }}</span></td>
              <td><strong>{{ $t->user->name ?? '-' }}</strong></td>
              <td>
                @if ($t->attendanceShift)
                  <span class="tag ok">{{ $t->attendanceShift->name }}</span>
                @else
                  <span class="mute">Inherits Default Shift / Global</span>
                @endif
              </td>
            </tr>
          @empty
            <tr><td colspan="4" class="mute">No active teachers found.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </form>
</div>
@endsection
