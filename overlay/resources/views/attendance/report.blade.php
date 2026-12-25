@extends('layout')
@section('title', 'Attendance report')
@section('content')
@php($isSuperAdmin = auth()->user()?->hasRole('super_admin'))
<div class="page-head">
  <div>
    <h1>Attendance report</h1>
    <p class="page-head-sub">Daily student and staff attendance logs by section.</p>
  </div>
  <div class="page-actions">
    @can('attendance.print')
      <a class="btn" href="{{ route('attendance.print.index') }}">Print PDF Center</a>
      @if ($section)
        <a class="btn sec" target="_blank" href="{{ route('attendance.print.sheet', ['type' => 'student', 'period' => 'daily', 'date' => $date, 'section_id' => $section->id]) }}">Print Student PDF</a>
      @endif
      @if ($teachers->isNotEmpty())
        <a class="btn sec" target="_blank" href="{{ route('attendance.print.sheet', ['type' => 'teacher', 'period' => 'daily', 'date' => $date]) }}">Print Teacher PDF</a>
      @endif
    @endcan
    @if (auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']))
      <a class="btn sec" href="{{ route('attendance.visual', ['date' => $date]) }}">Visual attendance</a>
    @endif
  </div>
</div>

@if (! empty($holiday))
<div class="ok" style="background:var(--warn-soft);border-color:rgba(178,80,0,0.28);color:var(--warn)">
  <span><strong>Holiday — {{ $holiday['title'] }}</strong> (no attendance required).</span>
  <span class="tag warn">{{ ucfirst($holiday['kind']) }}</span>
</div>
@endif

<form method="get" class="card row">
  <div><label>Section</label><select name="section_id" style="width:100%">@foreach ($sections as $s)<option value="{{ $s->id }}" @selected($section && $section->id === $s->id)>{{ $s->label() }}</option>@endforeach</select></div>
  <div><label>Date</label><input type="date" name="date" value="{{ $date }}" style="width:100%"></div>
  <div class="fit"><button>Show</button></div>
</form>

<div class="card">
  <div class="card-header">
    <h2>{{ $section?->label() ?? 'No section' }} — <span class="num">{{ $date }}</span></h2>
    @if ($rows)
      <div style="display:flex;flex-wrap:wrap;gap:.4rem">
        <span class="tag ok num">Present: {{ collect($rows)->where('status', 'present')->count() }}</span>
        <span class="tag warn num">Late: {{ collect($rows)->where('status', 'late')->count() }}</span>
        @if (! empty($holiday))
          <span class="tag warn num">Holiday: {{ collect($rows)->where('status', 'holiday')->count() }}</span>
        @else
          <span class="tag bad num">Absent: {{ collect($rows)->where('status', 'absent')->count() }}</span>
        @endif
      </div>
    @endif
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Roll</th><th>ID</th><th>Name</th><th>Status</th><th>In</th><th>Out</th>@if (! empty($canMarkSection) || $isSuperAdmin)<th>Actions</th>@endif</tr></thead>
      <tbody>
      @forelse ($rows as $r)
        @php($sRec = $r['rec'] ?? null)
        <tr>
          <td class="num">{{ $r['enrollment']->roll_no }}</td>
          <td><span class="uid">{{ $r['student']->uid }}</span></td>
          <td><strong>{{ $r['student']->name }}</strong></td>
          <td><span class="tag {{ $r['status'] === 'present' ? 'ok' : (in_array($r['status'], ['late', 'holiday'], true) ? 'warn' : 'bad') }}">{{ $r['status'] }}</span></td>
          <td class="num">{{ \App\Support\SchoolTime::fmt($r['check_in']) }}</td>
          <td class="num">{{ \App\Support\SchoolTime::fmt($r['check_out']) }}</td>
          @if (! empty($canMarkSection) || $isSuperAdmin)
            <td style="text-align:right">
              <div style="display:flex;flex-wrap:wrap;justify-content:flex-end;gap:.35rem;align-items:center">
                @if (! empty($canMarkSection))
                  @if (! $r['check_in'])
                    <form method="post" action="{{ route('attendance.student_mark') }}" class="inline">@csrf
                      <input type="hidden" name="student_id" value="{{ $r['student']->id }}">
                      <input type="hidden" name="date" value="{{ $date }}">
                      <button class="sec sm">Mark present</button>
                    </form>
                  @elseif (! $r['check_out'])
                    <form method="post" action="{{ route('attendance.student_mark') }}" class="inline">@csrf
                      <input type="hidden" name="student_id" value="{{ $r['student']->id }}">
                      <input type="hidden" name="date" value="{{ $date }}">
                      <button class="ghost sm">Check out</button>
                    </form>
                  @endif
                @endif

                @if ($isSuperAdmin && $sRec)
                  <details style="display:inline-block;text-align:left">
                    <summary class="btn sec sm" style="list-style:none;cursor:pointer">Edit</summary>
                    <form method="post" action="{{ route('attendance.records.update', $sRec->id) }}" class="inset-panel" style="margin-top:.35rem;display:flex;flex-wrap:wrap;gap:.35rem;align-items:center">
                      @csrf @method('PUT')
                      <select name="status" style="padding:.25rem .4rem;font-size:.8rem">
                        <option value="auto" selected>Auto (by Start Time)</option>
                        <option value="present">Force Present</option>
                        <option value="late">Force Late</option>
                      </select>
                      <input type="time" name="check_in_time" value="{{ $sRec->check_in_at?->format('H:i') }}" required style="padding:.25rem .4rem;font-size:.8rem">
                      <input type="time" name="check_out_time" value="{{ $sRec->check_out_at?->format('H:i') }}" style="padding:.25rem .4rem;font-size:.8rem" title="Check-out (optional)">
                      <label class="check-label" style="font-size:.76rem">
                        <input type="checkbox" name="clear_check_out" value="1">
                        <span>Clear Out</span>
                      </label>
                      <button type="submit" class="sm">Save</button>
                    </form>
                  </details>
                  <form method="post" action="{{ route('attendance.records.destroy', $sRec->id) }}" class="inline" data-confirm="Delete this attendance record for {{ $r['student']->name }}?">
                    @csrf @method('DELETE')
                    <button type="submit" class="bad-soft sm">Delete</button>
                  </form>
                @endif
              </div>
            </td>
          @endif
        </tr>
      @empty
        <tr><td colspan="{{ (! empty($canMarkSection) || $isSuperAdmin) ? 7 : 6 }}" class="mute">No students.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

@if ($teachers->isNotEmpty())
<div class="card">
  <h2>Teacher &amp; Staff attendance — <span class="num">{{ $date }}</span></h2>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Name</th><th>Shift</th><th>Status &amp; Details</th><th>In</th><th>Out</th>@if ($isSuperAdmin)<th>Super Admin Edit</th>@endif</tr></thead>
      <tbody>
      @foreach ($teachers as $row)
        @php($tRec = $row['rec'])
        @php($tStatus = $tRec?->status ?? (! empty($holiday) ? 'holiday' : 'absent'))
        @php($tShiftName = $tRec?->shift?->name ?? $row['teacher']->attendanceShift?->name)
        <tr>
          <td><span class="uid">{{ $row['teacher']->uid }}</span></td>
          <td><strong>{{ $row['teacher']->user->name ?? '-' }}</strong></td>
          <td class="mute" style="font-size:.82rem">{{ $tShiftName ?? 'Default' }}</td>
          <td>
            <span class="tag {{ $tStatus === 'present' ? 'ok' : (in_array($tStatus, ['late', 'holiday', 'leave', 'half_day', 'incomplete_punch'], true) ? 'warn' : 'bad') }}">{{ $tStatus }}</span>
            @if ($tRec && $tRec->late_minutes > 0)
              <span class="tag warn num" style="margin-left:.2rem">Late +{{ $tRec->late_minutes }}m</span>
            @endif
            @if ($tRec && $tRec->early_leave_minutes > 0)
              <span class="tag warn num" style="margin-left:.2rem">Early -{{ $tRec->early_leave_minutes }}m</span>
            @endif
            @if ($tRec && $tRec->is_incomplete_punch && $tStatus !== 'incomplete_punch')
              <span class="tag warn" style="margin-left:.2rem">Incomplete</span>
            @endif
            @if ($tRec && ($tRec->is_manual_override || $tRec->source === 'manual'))
              <span class="tag" style="margin-left:.2rem">Manual Override</span>
            @endif
          </td>
          <td class="num">{{ $tRec?->check_in_at ? \App\Support\SchoolTime::fmt($tRec->check_in_at) : '-' }}</td>
          <td class="num">{{ $tRec?->check_out_at ? \App\Support\SchoolTime::fmt($tRec->check_out_at) : '-' }}</td>
          @if ($isSuperAdmin)
            <td style="text-align:right">
              @if ($tRec)
                <div style="display:flex;flex-wrap:wrap;justify-content:flex-end;gap:.35rem;align-items:center">
                  <details style="display:inline-block;text-align:left">
                    <summary class="btn sec sm" style="list-style:none;cursor:pointer">Edit</summary>
                    <form method="post" action="{{ route('attendance.records.update', $tRec->id) }}" class="inset-panel" style="margin-top:.35rem;display:flex;flex-wrap:wrap;gap:.35rem;align-items:center">
                      @csrf @method('PUT')
                      <select name="status" style="padding:.25rem .4rem;font-size:.8rem">
                        <option value="auto" selected>Auto (by Start Time)</option>
                        <option value="present">Force Present</option>
                        <option value="late">Force Late</option>
                      </select>
                      <input type="time" name="check_in_time" value="{{ $tRec->check_in_at?->format('H:i') }}" required style="padding:.25rem .4rem;font-size:.8rem">
                      <input type="time" name="check_out_time" value="{{ $tRec->check_out_at?->format('H:i') }}" style="padding:.25rem .4rem;font-size:.8rem" title="Check-out (optional)">
                      <label class="check-label" style="font-size:.76rem">
                        <input type="checkbox" name="clear_check_out" value="1">
                        <span>Clear Out</span>
                      </label>
                      <button type="submit" class="sm">Save</button>
                    </form>
                  </details>
                  <form method="post" action="{{ route('attendance.records.destroy', $tRec->id) }}" class="inline" data-confirm="Delete this attendance record for {{ $row['teacher']->user->name ?? $row['teacher']->uid }}?">
                    @csrf @method('DELETE')
                    <button type="submit" class="bad-soft sm">Delete</button>
                  </form>
                </div>
              @else
                <span class="mute" style="font-size:.78rem">No record</span>
              @endif
            </td>
          @endif
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
</div>
@endif
@endsection
