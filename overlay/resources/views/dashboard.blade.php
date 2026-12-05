@extends('layout')
@section('title', 'Dashboard')
@section('content')
<div class="page-head">
  <div>
    <h1>Dashboard</h1>
    <p class="page-head-sub">Live school overview &middot; <span class="num">{{ $todayDate }}</span></p>
  </div>
  <div class="page-actions">
    @can('scan.use')
      <a class="btn" href="{{ route('scan') }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"><path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M4 17v2a1 1 0 0 0 1 1h2M17 20h2a1 1 0 0 0 1-1v-2M7 12h10"/></svg>
        Scan an ID
      </a>
    @endcan
    @can('attendance.scan')
      <a class="btn sec" href="{{ route('attendance.kiosk') }}">Attendance scan</a>
    @endcan
  </div>
</div>

{{-- Quick Shortcuts --}}
<div class="card" style="padding:.95rem 1.15rem">
  <div class="eyebrow" style="margin-bottom:.6rem">Quick Shortcuts</div>
  <div style="display:flex;flex-wrap:wrap;gap:.5rem">
    @can('fees.invoice')
      <a class="btn sec sm" href="{{ route('fees.index') }}">Fees overview</a>
      <a class="btn sec sm" href="{{ route('fees.dues') }}">Dues list</a>
      <a class="btn sec sm" href="{{ route('fees.collection') }}">Collection report</a>
    @endcan
    @can('attendance.view')
      <a class="btn sec sm" href="{{ route('attendance.report') }}">Attendance report</a>
    @endcan
    @if (auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']))
      <a class="btn sec sm" href="{{ route('attendance.visual') }}">Visual attendance</a>
    @endif
    @can('students.view')
      <a class="btn sec sm" href="{{ route('students.index') }}">Students</a>
    @endcan
    @can('results.marks')
      <a class="btn sec sm" href="{{ route('results.index') }}">Exam &amp; Results</a>
    @endcan
    @if (Route::has('routines.index'))
      <a class="btn sec sm" href="{{ route('routines.index') }}">Routines &amp; Holidays</a>
    @endif
    @can('students.create')
      <a class="btn sec sm" href="{{ route('students.create') }}">+ New admission</a>
    @endcan
    @can('teachers.manage')
      <a class="btn sec sm" href="{{ route('teachers.index') }}">Staff directory</a>
      <a class="btn sec sm" href="{{ route('teachers.create') }}">+ New staff</a>
    @endcan
    @can('staff.manage')
      <a class="btn sec sm" href="{{ route('access.index') }}">Access control</a>
    @endcan
  </div>
</div>

{{-- Live Fee & Billing Overview (Principal, Super Admin, Accountant) --}}
@if ($canSeeFees && $feeStats)
<div class="grid">
  <div class="card stat-card">
    <div class="stat-label">Collected today</div>
    <div class="stat">৳ {{ number_format($feeStats['today_amount'], 2) }}</div>
    <div class="mute num">{{ $feeStats['today_count'] }} payment(s) today</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">This month ({{ $feeStats['month_label'] }})</div>
    <div class="stat">৳ {{ number_format($feeStats['month_amount'], 2) }}</div>
    <div class="mute num">{{ $feeStats['month_count'] }} payment(s) this month</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Current dues</div>
    <div class="stat" style="color:var(--bad)">৳ {{ number_format($feeStats['due_amount'], 2) }}</div>
    <div class="mute num">{{ $feeStats['due_students'] }} student(s) &middot; Overdue ৳ {{ number_format($feeStats['overdue_amount'], 2) }}</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Total collected overall</div>
    <div class="stat">৳ {{ number_format($feeStats['total_amount'], 2) }}</div>
    <div class="mute num">{{ $feeStats['total_count'] }} payment(s) total</div>
  </div>
</div>
@endif

{{-- Attendance & People Overview --}}
<div class="grid">
  <div class="card stat-card">
    <div class="stat-label">Active students</div>
    <div class="stat">{{ $students }}</div>
    <div class="mute num">Attended today: {{ $presentToday }} ({{ $students > 0 ? round(($presentToday / $students) * 100) : 0 }}%)</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Present today (students)</div>
    <div class="stat" style="color:var(--ok)">{{ $presentToday }}</div>
    <div class="mute num">On time: {{ $onTimeToday }} &middot; Late: {{ $lateToday }}</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">{{ $todayHoliday ? 'Holiday today' : 'Absent today (students)' }}</div>
    <div class="stat" style="color:{{ $todayHoliday ? 'var(--warn)' : ($absentToday > 0 ? 'var(--warn)' : 'var(--ink)') }}">{{ $todayHoliday ? 'Off' : $absentToday }}</div>
    <div class="mute num">{{ $todayHoliday ? $todayHoliday['title'] : "Out of {$students} active students" }}</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Active teachers</div>
    <div class="stat">{{ $teachers }}</div>
    @if ($teacherHierarchy)
      <div class="mute num">Head: {{ $teacherHierarchy['head'] }} &middot; Class: {{ $teacherHierarchy['class_teachers'] }} &middot; Subject: {{ $teacherHierarchy['subject_teachers'] }}</div>
    @endif
  </div>
</div>

{{-- Today's Payments Feed (Accountant -> Principal live visibility) --}}
@if ($canSeeFees)
<div class="card">
  <div class="card-header">
    <h2>Today's bill collections</h2>
    @can('fees.invoice')
      <a class="btn sec sm" href="{{ route('fees.collection') }}">Full collection report &rarr;</a>
    @endcan
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Receipt</th><th>Student</th><th>Invoice</th><th>Collected by</th><th>Time</th><th class="num">Amount</th></tr></thead>
      <tbody>
      @forelse ($todayPayments as $p)
        <tr>
          <td><a class="uid" href="{{ route('fees.receipt', $p) }}">{{ $p->receipt_no }}</a></td>
          <td><strong>{{ $p->invoice?->enrollment?->student?->name ?? '-' }}</strong></td>
          <td>{{ $p->invoice?->title ?? '-' }}</td>
          <td>{{ $p->receiver?->name ?? '-' }}</td>
          <td class="num">{{ \App\Support\SchoolTime::fmt($p->paid_at) }}</td>
          <td class="num"><strong>৳ {{ number_format($p->amount, 2) }}</strong></td>
        </tr>
      @empty
        <tr><td colspan="6" class="mute">No payments collected today yet.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endif

{{-- Class-wise Student Attendance Today --}}
@can('attendance.view')
<div class="card">
  <div class="card-header">
    <h2>Class-wise attendance today</h2>
    <a class="btn sec sm" href="{{ route('attendance.report') }}">Detailed report &rarr;</a>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Class / Section</th><th>Class Teacher</th><th class="num">Students</th><th class="num">Present</th><th class="num">Late</th><th class="num">Absent</th><th></th></tr></thead>
      <tbody>
      @forelse ($classAttendance as $row)
        <tr>
          <td><strong>{{ $row['label'] }}</strong></td>
          <td>{{ $row['class_teacher'] ?? '-' }}</td>
          <td class="num">{{ $row['total'] }}</td>
          <td class="num"><span class="tag ok">{{ $row['present'] }}</span></td>
          <td class="num"><span class="tag warn">{{ $row['late'] }}</span></td>
          <td class="num">
            @if ($todayHoliday)
              <span class="tag warn">Holiday</span>
            @else
              <span class="tag {{ $row['absent'] > 0 ? 'bad' : '' }}">{{ $row['absent'] }}</span>
            @endif
          </td>
          <td style="text-align:right"><a class="btn sec sm" href="{{ route('attendance.report', ['section_id' => $row['section']->id, 'date' => $todayDate]) }}">View</a></td>
        </tr>
      @empty
        <tr><td colspan="7" class="mute">No active class enrollments for the current academic year.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endcan

@foreach (glob(resource_path('views/widgets/*.blade.php')) ?: [] as $widgetFile)
  @include('widgets.' . basename($widgetFile, '.blade.php'))
@endforeach
@endsection
