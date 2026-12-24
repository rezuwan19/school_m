@extends('layout')
@section('title', 'Visual attendance')
@section('content')
<div class="page-head">
  <div>
    <h1>Visual attendance</h1>
    <p class="page-head-sub">
      @if ($canSeeHeadmaster)
        Principal &amp; Super Admin view — Headmaster, Teachers, and Student attendance.
      @else
        Headmaster view — Supervised Teachers and Student attendance.
      @endif
    </p>
  </div>
  <div class="page-actions">
    @can('attendance.print')
      <a class="btn sec" href="{{ route('attendance.print.index') }}">Print PDF</a>
    @endcan
    @can('attendance.scan')
      <a class="btn" href="{{ route('attendance.kiosk') }}">Open Gate Barcode Scanner</a>
    @endcan
    <a class="btn sec" href="{{ route('attendance.report', ['date' => $date]) }}">Standard report</a>
  </div>
</div>

{{-- Date Switcher --}}
<form method="get" action="{{ route('attendance.visual') }}" class="card row">
  <div>
    <label for="visual-date">Attendance date</label>
    <input id="visual-date" type="date" name="date" value="{{ $date }}" style="width:100%">
  </div>
  @if ($selectedSection)
    <input type="hidden" name="section_id" value="{{ $selectedSection->id }}">
  @endif
  <div class="fit"><button>Show date</button></div>
</form>

@if ($holiday)
<div class="ok" style="background:var(--warn-soft);border-color:rgba(178,80,0,0.28);color:var(--warn)">
  <div>
    <strong>Holiday — {{ $holiday['title'] }}</strong>
    <div style="font-size:.86rem;opacity:.9">Attendance is not required on this date. Unscanned teachers and students are passed as <strong>Holiday</strong>.</div>
  </div>
  <span class="tag warn">{{ ucfirst($holiday['kind']) }}</span>
</div>
@endif

{{-- Top Visual Counters: Teachers & Students (2 primary outcomes: Present vs Absent / Holiday) --}}
<div class="grid">
  <div class="card stat-card">
    <div class="stat-label">Teachers present ({{ $date }})</div>
    <div class="stat" style="color:var(--ok)">{{ $teacherStats['present'] }} <span class="mute" style="font-size:1rem;font-weight:500">/ {{ $teacherStats['total'] }}</span></div>
    <div class="mute num">
      @if ($holiday)
        Holiday: {{ $teacherStats['holiday'] }}
      @else
        Absent: {{ $teacherStats['absent'] }}
      @endif
    </div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Students present ({{ $date }})</div>
    <div class="stat" style="color:var(--ok)">{{ $studentStats['present'] }} <span class="mute" style="font-size:1rem;font-weight:500">/ {{ $studentStats['total'] }}</span></div>
    <div class="mute num">
      @if ($holiday)
        Holiday: {{ $studentStats['holiday'] }}
      @else
        Absent: {{ $studentStats['absent'] }}
      @endif
    </div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Student attendance rate</div>
    @php($stuPct = $studentStats['total'] > 0 ? round(($studentStats['present'] / $studentStats['total']) * 100) : 0)
    <div class="stat">{{ $holiday ? 'Holiday' : $stuPct . '%' }}</div>
    <div style="margin-top:.35rem;height:7px;border-radius:99px;background:var(--surface-3);overflow:hidden">
      <div style="height:100%;width:{{ $holiday ? 100 : $stuPct }}%;background:{{ $holiday ? 'var(--warn)' : 'var(--ok)' }};border-radius:99px"></div>
    </div>
  </div>
</div>

{{-- Class-wise Visual Progress Cards --}}
<div class="card">
  <div class="card-header">
    <h2>Class-wise student attendance ({{ $date }})</h2>
    <span class="mute">Select a class card to inspect or mark individual students.</span>
  </div>
  @if ($classCards->isEmpty())
    <p class="mute">No active class enrollments for the current academic year.</p>
  @else
    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(225px,1fr));margin-bottom:0">
      @foreach ($classCards as $c)
        @php($isSel = $selectedSection && $selectedSection->id === $c['section']->id)
        <a href="{{ route('attendance.visual', ['date' => $date, 'section_id' => $c['section']->id]) }}"
           class="inset-panel"
           style="display:block;color:inherit;text-decoration:none;border-color:{{ $isSel ? 'var(--pri)' : 'var(--line)' }};box-shadow:{{ $isSel ? '0 0 0 2px var(--pri-soft)' : 'none' }}">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:.4rem;margin-bottom:.35rem">
            <strong>{{ $c['label'] }}</strong>
            @if ($holiday)
              <span class="tag warn">Holiday</span>
            @else
              <span class="tag {{ $c['pct'] >= 75 ? 'ok' : ($c['pct'] >= 40 ? 'warn' : 'bad') }} num">{{ $c['pct'] }}%</span>
            @endif
          </div>
          <div class="mute" style="font-size:.8rem;margin-bottom:.55rem">Class teacher: {{ $c['class_teacher'] ?? '-' }}</div>
          <div style="height:6px;border-radius:99px;background:var(--surface-3);overflow:hidden;margin-bottom:.5rem">
            <div style="height:100%;width:{{ $holiday ? 100 : $c['pct'] }}%;background:{{ $holiday ? 'var(--warn)' : 'var(--ok)' }};border-radius:99px"></div>
          </div>
          <div class="mute num" style="font-size:.82rem">
            Present: <strong>{{ $c['present'] }}</strong> &middot;
            @if ($holiday)
              Holiday: <strong>{{ $c['holiday'] }}</strong>
            @else
              Absent: <strong>{{ $c['absent'] }}</strong>
            @endif
          </div>
        </a>
      @endforeach
    </div>
  @endif
</div>

{{-- Supervised Teacher Attendance --}}
<div class="card">
  <div class="card-header">
    <h2>{{ $canSeeHeadmaster ? 'Headmaster & Teachers attendance' : 'Teachers attendance (under Headmaster)' }}</h2>
    <span class="tag num">{{ $teacherStats['present'] }} / {{ $teacherStats['total'] }} present</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Name</th><th>Position</th><th>Outcome</th><th>In</th><th>Out</th><th></th></tr></thead>
      <tbody>
      @forelse ($teacherRows as $row)
        <tr>
          <td><span class="uid">{{ $row['teacher']->uid }}</span></td>
          <td><strong>{{ $row['teacher']->user->name ?? '-' }}</strong></td>
          <td>
            @if ($row['is_head'])
              <span class="tag ok">Headmaster</span>
            @else
              <span class="tag">{{ $row['teacher']->designation ?? 'Teacher' }}</span>
            @endif
          </td>
          <td>
            @if ($row['is_present'])
              <span class="tag ok">Present</span>
              @if ($row['status'] === 'late')<span class="tag warn">Late</span>@endif
            @elseif ($row['status'] === 'holiday')
              <span class="tag warn">Holiday</span>
            @else
              <span class="tag bad">Absent</span>
            @endif
          </td>
          <td class="num">{{ $row['check_in'] ?? '-' }}</td>
          <td class="num">{{ $row['check_out'] ?? '-' }}</td>
          <td style="text-align:right">
            @if (! $row['check_in'])
              <form method="post" action="{{ route('attendance.visual.mark') }}" class="inline">@csrf
                <input type="hidden" name="person_type" value="teacher">
                <input type="hidden" name="person_id" value="{{ $row['teacher']->id }}">
                <input type="hidden" name="date" value="{{ $date }}">
                <button class="sec sm">Mark present</button>
              </form>
            @elseif (! $row['check_out'])
              <form method="post" action="{{ route('attendance.visual.mark') }}" class="inline">@csrf
                <input type="hidden" name="person_type" value="teacher">
                <input type="hidden" name="person_id" value="{{ $row['teacher']->id }}">
                <input type="hidden" name="date" value="{{ $date }}">
                <button class="ghost sm">Check out</button>
              </form>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="7" class="mute">No teachers in this view.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

{{-- Selected Class Student Roster --}}
@if ($selectedSection)
<div class="card">
  <div class="card-header">
    <h2>{{ $selectedSection->label() }} — Students ({{ $date }})</h2>
    <span class="mute num">{{ count($studentRows) }} student(s)</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Roll</th><th>ID</th><th>Name</th><th>Outcome</th><th>In</th><th>Out</th><th></th></tr></thead>
      <tbody>
      @forelse ($studentRows as $r)
        @php($isPresent = in_array($r['status'], ['present', 'late'], true))
        <tr>
          <td class="num">{{ $r['enrollment']->roll_no }}</td>
          <td><span class="uid">{{ $r['student']->uid }}</span></td>
          <td><strong>{{ $r['student']->name }}</strong></td>
          <td>
            @if ($isPresent)
              <span class="tag ok">Present</span>
              @if ($r['status'] === 'late')<span class="tag warn">Late</span>@endif
            @elseif ($r['status'] === 'holiday')
              <span class="tag warn">Holiday</span>
            @else
              <span class="tag bad">Absent</span>
            @endif
          </td>
          <td class="num">{{ \App\Support\SchoolTime::fmt($r['check_in']) }}</td>
          <td class="num">{{ \App\Support\SchoolTime::fmt($r['check_out']) }}</td>
          <td style="text-align:right">
            @if (! $r['check_in'])
              <form method="post" action="{{ route('attendance.visual.mark') }}" class="inline">@csrf
                <input type="hidden" name="person_type" value="student">
                <input type="hidden" name="person_id" value="{{ $r['student']->id }}">
                <input type="hidden" name="date" value="{{ $date }}">
                <button class="sec sm">Mark present</button>
              </form>
            @elseif (! $r['check_out'])
              <form method="post" action="{{ route('attendance.visual.mark') }}" class="inline">@csrf
                <input type="hidden" name="person_type" value="student">
                <input type="hidden" name="person_id" value="{{ $r['student']->id }}">
                <input type="hidden" name="date" value="{{ $date }}">
                <button class="ghost sm">Check out</button>
              </form>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="7" class="mute">No students in this section.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endif

{{-- Holiday & Weekly Holiday Calendar Management --}}
<div class="card">
  <h2>Holidays &amp; Weekly Off-days</h2>
  <p class="mute" style="margin-bottom:.85rem">Days marked here are automatically treated as <strong>Holiday</strong>—no attendance is required for teachers or students.</p>

  <form method="post" action="{{ route('attendance.holidays.weekly') }}" class="inset-panel" style="margin-bottom:1rem">@csrf
    <div class="eyebrow" style="margin-bottom:.45rem">Weekly Holidays</div>
    <div style="display:flex;flex-wrap:wrap;gap:.6rem 1.1rem;align-items:center">
      @foreach ($weekdays as $dayKey => $dayLabel)
        <label class="check-label">
          <input type="checkbox" name="days[]" value="{{ $dayKey }}" @checked(in_array($dayKey, $weeklyDays, true))>
          <span>{{ $dayLabel }}</span>
        </label>
      @endforeach
      <button class="sec sm" style="margin-left:auto">Save weekly holidays</button>
    </div>
  </form>

  <form method="post" action="{{ route('attendance.holidays.store') }}" class="row" style="margin-bottom:1rem">@csrf
    <div><label>Custom holiday date</label><input type="date" name="holiday_date" value="{{ $date }}" required style="width:100%"></div>
    <div style="flex:2"><label>Holiday title / reason</label><input name="title" placeholder="e.g. Victory Day / Eid Holiday" required style="width:100%"></div>
    <div class="fit"><button>Add holiday</button></div>
  </form>

  <div class="table-wrap">
    <table>
      <thead><tr><th>Date</th><th>Holiday</th><th></th></tr></thead>
      <tbody>
      @forelse ($customHolidays as $h)
        <tr>
          <td class="num" style="width:9rem">{{ $h->holiday_date->toDateString() }}</td>
          <td><strong>{{ $h->title }}</strong></td>
          <td style="text-align:right">
            <form method="post" action="{{ route('attendance.holidays.destroy', $h) }}" data-confirm="Remove holiday on {{ $h->holiday_date->toDateString() }}?" data-confirm-title="Remove holiday" data-confirm-action="Remove">@csrf @method('DELETE')
              <button class="bad-soft sm">Remove</button>
            </form>
          </td>
        </tr>
      @empty
        <tr><td colspan="3" class="mute">No custom holidays added yet.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
