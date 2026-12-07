@extends('layout')
@section('title', 'My Attendance')
@section('content')
<div class="page-head">
  <div>
    <h1>My Attendance</h1>
    <p class="page-head-sub">
      @if ($myTeacher)
        Personal attendance history for <strong>{{ auth()->user()->name }}</strong> (<span class="uid">{{ $myTeacher->uid }}</span> &middot; Emp <span class="num">{{ $myTeacher->employee_no }}</span>) &middot; {{ $monthLabel }}
      @else
        Personal staff attendance log
      @endif
    </p>
  </div>
  <form method="get" action="{{ route('attendance.mine') }}" class="row" style="align-items:center;gap:.5rem;margin:0">
    <div>
      <input type="month" name="month" value="{{ $month }}" style="width:10.5rem">
    </div>
    <div class="fit">
      <button type="submit" class="sec sm">Show Month</button>
    </div>
    @if ($month !== today()->format('Y-m'))
      <div class="fit">
        <a class="btn sec sm" href="{{ route('attendance.mine') }}">This Month</a>
      </div>
    @endif
  </form>
</div>

@if (! $myTeacher)
  <div class="card">
    <h2>No Staff Attendance Profile Attached</h2>
    <p class="mute">Your account ({{ auth()->user()->getRoleNames()->implode(', ') ?: 'Admin' }}) is an administrative account and does not have a personal Staff ID card for attendance tracking.</p>
    @can('attendance.view')
      <div style="margin-top:.75rem">
        <a class="btn sec" href="{{ route('attendance.report') }}">Open School Attendance Report &rarr;</a>
      </div>
    @endcan
  </div>
@else
  <div class="grid">
    <div class="card stat-card">
      <div class="stat-label">Total Attended ({{ $monthLabel }})</div>
      <div class="stat num" style="color:var(--ok)">{{ $stats['attended'] }}</div>
      <div class="mute num">On time: {{ $stats['present'] }} &middot; Late: {{ $stats['late'] }}</div>
    </div>
    <div class="card stat-card">
      <div class="stat-label">On Time (Present)</div>
      <div class="stat num" style="color:var(--ok)">{{ $stats['present'] }}</div>
      <div class="mute">Arrived within school start time</div>
    </div>
    <div class="card stat-card">
      <div class="stat-label">Late Days</div>
      <div class="stat num" style="color:var(--warn)">{{ $stats['late'] }}</div>
      <div class="mute">Checked in after grace time</div>
    </div>
    <div class="card stat-card">
      <div class="stat-label">Absent Days</div>
      <div class="stat num" style="color:{{ $stats['absent'] > 0 ? 'var(--bad)' : 'var(--ink)' }}">{{ $stats['absent'] }}</div>
      <div class="mute num">Holidays in month: {{ $stats['holidays'] }}</div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2>Daily Check-In &amp; Check-Out Log — {{ $monthLabel }}</h2>
      <span class="tag num">{{ $myTeacher->designation ?? 'Staff' }}</span>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Date</th>
            <th>Day</th>
            <th>Status</th>
            <th>Check-In Time</th>
            <th>Check-Out Time</th>
            <th>Duration / Note</th>
          </tr>
        </thead>
        <tbody>
        @foreach ($days as $d)
          @if ($d['status'] === 'upcoming' || $d['status'] === 'before_joining')
            @continue
          @endif
          <tr style="{{ $d['is_today'] ? 'background:rgba(0,113,227,.05)' : '' }}">
            <td class="num">
              <strong>{{ $d['date'] }}</strong>
              @if ($d['is_today'])<span class="tag ok" style="margin-left:.35rem">Today</span>@endif
            </td>
            <td>{{ $d['day_name'] }}</td>
            <td>
              @if ($d['status'] === 'present')
                <span class="tag ok">Present</span>
              @elseif ($d['status'] === 'late')
                <span class="tag warn">Late</span>
              @elseif ($d['status'] === 'holiday')
                <span class="tag warn">Holiday</span>
              @else
                <span class="tag bad">Absent</span>
              @endif
            </td>
            <td class="num"><strong>{{ $d['check_in'] ?? '-' }}</strong></td>
            <td class="num">{{ $d['check_out'] ?? '-' }}</td>
            <td class="mute" style="font-size:.83rem">
              @if ($d['holiday_title'])
                {{ $d['holiday_title'] }}
              @elseif ($d['duration'])
                {{ $d['duration'] }}
              @elseif ($d['check_in'] && ! $d['check_out'])
                Checked in
              @else
                -
              @endif
            </td>
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>
  </div>
@endif
@endsection
