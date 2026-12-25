@extends('layout')
@section('title', 'Monthly Teacher Attendance')
@section('content')
<div class="page-head">
  <div>
    <h1>Monthly Teacher &amp; Staff Attendance</h1>
    <p class="page-head-sub">{{ $monthLabel }} &middot; Working days elapsed: <strong class="num">{{ $totalWorkingDays }}</strong>. Click any teacher to inspect date-by-date IN/OUT logs.</p>
  </div>
  <div class="page-actions">
    @can('attendance.print')
      <a class="btn" target="_blank" href="{{ route('attendance.print.sheet', ['type' => 'teacher', 'period' => 'monthly', 'month' => $month]) }}">Print Monthly PDF</a>
      <a class="btn sec" href="{{ route('attendance.print.pdf', ['type' => 'teacher', 'period' => 'monthly', 'month' => $month, 'download' => 1]) }}">Download PDF</a>
    @endcan
    <a class="btn sec" href="{{ route('attendance.report') }}">Daily Report</a>
    <a class="btn sec" href="{{ route('dashboard') }}">&larr; Dashboard</a>
  </div>
</div>

<form method="get" action="{{ route('attendance.teachers.monthly') }}" class="card row" style="margin-bottom:1rem;align-items:end">
  <div>
    <label for="att-month">Select Month</label>
    <input id="att-month" type="month" name="month" value="{{ $month }}" style="width:100%">
  </div>
  <div class="fit">
    <button type="submit">Load Month</button>
  </div>
</form>

<div class="card">
  <div class="card-header">
    <h2>Teacher Attendance Summary — {{ $monthLabel }}</h2>
    <span class="tag num">{{ count($rows) }} staff</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Name &amp; Designation</th>
          <th class="num">Attended</th>
          <th class="num">On Time</th>
          <th class="num">Late</th>
          <th class="num">Incomplete</th>
          <th class="num">Leave</th>
          <th class="num">Absent</th>
          <th class="num">Rate</th>
          <th style="text-align:right">Date-by-Date</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($rows as $row)
          @php
            $t = $row['teacher'];
          @endphp
          <tr>
            <td><a class="uid" href="{{ route('teachers.show', $t->uid) }}?att_month={{ $month }}#attendance-history">{{ $t->uid }}</a></td>
            <td>
              <strong><a href="{{ route('teachers.show', $t->uid) }}?att_month={{ $month }}#attendance-history" style="color:inherit;text-decoration:none">{{ $t->user->name ?? '-' }}</a></strong>
              <div class="mute" style="font-size:.78rem">{{ $t->designation ?? 'Teacher' }}@if ($t->employee_no) &middot; {{ $t->employee_no }}@endif</div>
            </td>
            <td class="num"><strong>{{ $row['attended'] }}</strong></td>
            <td class="num"><span class="tag ok">{{ $row['present'] }}</span></td>
            <td class="num"><span class="tag {{ $row['late'] > 0 ? 'warn' : '' }}">{{ $row['late'] }}</span></td>
            <td class="num"><span class="tag {{ $row['incomplete'] > 0 ? 'warn' : '' }}">{{ $row['incomplete'] }}</span></td>
            <td class="num">{{ $row['leave'] }}</td>
            <td class="num"><span class="tag {{ $row['absent'] > 0 ? 'bad' : '' }}">{{ $row['absent'] }}</span></td>
            <td class="num"><strong>{{ $row['pct'] }}%</strong></td>
            <td style="text-align:right">
              <a class="btn sec sm" href="{{ route('teachers.show', $t->uid) }}?att_month={{ $month }}#attendance-history">View Dates &rarr;</a>
            </td>
          </tr>
        @empty
          <tr><td colspan="10" class="mute">No active teachers found.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
