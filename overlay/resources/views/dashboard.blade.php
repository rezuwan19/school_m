@extends('layout')
@section('title', 'Dashboard')
@section('content')
@php
  $dashUser = auth()->user();
  $myStaffProfile = $dashUser?->teacher;
  $dashIsLead = $dashUser?->hasAnyRole(['super_admin', 'principal', 'head_teacher']) ?? false;
  $dashCanUseIdScan = $dashUser && ($dashUser->can('attendance.scan') || $dashIsLead || $dashUser->hasRole('accountant'));
  $dashCanSeeClassReport = $dashUser && $dashUser->can('attendance.view') && ($dashIsLead || ($myStaffProfile && ($myStaffProfile->can_take_all_attendance || $myStaffProfile->sectionsHeaded()->exists())));
  $dashPendingStaffReqs = $dashIsLead ? \App\Models\TeacherProfileUpdateRequest::where('status', 'pending')->count() : 0;
  $myOwnPendingReq = $myStaffProfile ? \App\Models\TeacherProfileUpdateRequest::where('teacher_id', $myStaffProfile->id)->where('status', 'pending')->exists() : false;
@endphp
<div class="page-head">
  <div>
    <h1>Dashboard</h1>
    <p class="page-head-sub">Live school overview &middot; <span class="num">{{ $todayDate }}</span></p>
  </div>
  <div class="page-actions">
    @if ($myStaffProfile && Route::has('my_profile.edit'))
      <a class="btn sec" href="{{ route('my_profile.edit') }}">Edit My Profile &amp; Photo</a>
    @endif
    @if ($myStaffProfile && Route::has('attendance.mine'))
      <a class="btn" href="{{ route('attendance.mine') }}">My Attendance</a>
    @endif
    @if ($dashCanUseIdScan && $dashUser->can('scan.use'))
      <a class="btn {{ $myStaffProfile ? 'sec' : '' }}" href="{{ route('scan') }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"><path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M4 17v2a1 1 0 0 0 1 1h2M17 20h2a1 1 0 0 0 1-1v-2M7 12h10"/></svg>
        Scan an ID
      </a>
    @endif
    @can('attendance.scan')
      <a class="btn sec" href="{{ route('attendance.kiosk') }}">Attendance scan</a>
    @endcan
  </div>
</div>

{{-- Universal Search (Teachers & Students) --}}
@if (Route::has('search.index') && ($dashUser?->can('students.view') || $dashUser?->can('teachers.manage') || $dashIsLead))
<form method="get" action="{{ route('search.index') }}" class="card" style="padding:.85rem 1.15rem;margin-bottom:1rem">
  <div class="row" style="align-items:end;gap:.55rem">
    <div style="flex:2.5">
      <label for="dash-univ-q">Universal Search (Teachers &amp; Students)</label>
      <input id="dash-univ-q" name="q" placeholder="Search by Name, UID (S.../T...), Employee/Admission No., or Phone..." style="width:100%">
    </div>
    <div>
      <label for="dash-univ-scope">Category</label>
      <select id="dash-univ-scope" name="scope" style="width:100%">
        <option value="all">All (Teachers, Students &amp; Receipts)</option>
        @if ($dashUser?->can('teachers.manage') || $dashIsLead)
          <option value="teachers">Teachers &amp; Staff</option>
        @endif
        @if ($dashUser?->can('students.view'))
          <option value="students">Students</option>
        @endif
        @if ($canSeeFees || $dashIsLead)
          <option value="receipts">Money Receipts (Bills)</option>
        @endif
      </select>
    </div>
    <div class="fit"><button type="submit">Search</button></div>
  </div>
</form>
@endif

{{-- Quick Shortcuts --}}
<div class="card" style="padding:.95rem 1.15rem">
  <div class="eyebrow" style="margin-bottom:.6rem">Quick Shortcuts</div>
  <div style="display:flex;flex-wrap:wrap;gap:.5rem">
    @can('fees.invoice')
      <a class="btn sec sm" href="{{ route('fees.index') }}">Fees overview</a>
      <a class="btn sec sm" href="{{ route('fees.dues') }}">Dues list</a>
      <a class="btn sec sm" href="{{ route('fees.collection') }}">Collection report</a>
      <a class="btn sec sm" href="{{ route('search.index', ['scope' => 'receipts']) }}">Money Receipts (Bills)</a>
    @endcan
    @if ($myStaffProfile && Route::has('attendance.mine'))
      <a class="btn sec sm" href="{{ route('attendance.mine') }}">My attendance</a>
    @endif
    @if ($dashCanSeeClassReport)
      <a class="btn sec sm" href="{{ route('attendance.report') }}">{{ $dashIsLead ? 'Attendance report' : 'My class attendance' }}</a>
    @endif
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
      @if (Route::has('audit_logs.index'))
        <a class="btn sec sm" href="{{ route('audit_logs.index') }}">Audit logs</a>
      @endif
      @if (Route::has('admin.backups.index'))
        <a class="btn sec sm" href="{{ route('admin.backups.index') }}">Backup System</a>
      @endif
    @endcan
    @if (Route::has('account.edit'))
      <a class="btn sec sm" href="{{ route('account.edit') }}#change-password">My Account &amp; Change Password</a>
    @endif
  </div>
</div>

@if ($dashPendingStaffReqs > 0 && Route::has('fees.approvals'))
<div class="card" style="border:2px solid var(--warn);background:rgba(245,158,11,.06);padding:.85rem 1.15rem;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.75rem">
  <div>
    <span class="tag warn num">{{ $dashPendingStaffReqs }} Pending</span>
    <strong style="margin-left:.45rem">Teacher / Staff profile update request(s) awaiting approval.</strong>
  </div>
  <a class="btn sm" href="{{ route('fees.approvals') }}#staff-profile-requests">Review Requests &rarr;</a>
</div>
@endif

@if ($myStaffProfile)
<div class="card" style="padding:.95rem 1.15rem">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.75rem">
    <div>
      <div class="eyebrow">My Staff Account</div>
      <div style="margin-top:.2rem">
        <strong>{{ auth()->user()->name }}</strong>
        @if ($myStaffProfile->designation) &middot; <span class="tag">{{ $myStaffProfile->designation }}</span> @endif
        &middot; ID: <span class="uid">{{ $myStaffProfile->uid }}</span>
        &middot; Emp No.: <span class="num">{{ $myStaffProfile->employee_no }}</span>
        @if ($myOwnPendingReq) &middot; <span class="tag warn">Profile Update Pending Approval</span> @endif
      </div>
    </div>
    <div style="display:flex;gap:.45rem;flex-wrap:wrap">
      @if (Route::has('my_profile.edit'))
        <a class="btn sm" href="{{ route('my_profile.edit') }}">Edit Full Profile &amp; Photo</a>
      @endif
      @if (Route::has('attendance.mine'))
        <a class="btn sec sm" href="{{ route('attendance.mine') }}">My Attendance</a>
      @endif
      @if (Route::has('account.edit'))
        <a class="btn sec sm" href="{{ route('account.edit') }}#change-password">Change My Password</a>
      @endif
    </div>
  </div>
</div>
@endif

{{-- Personal Attendance Overview for Teachers & Staff (strictly own attendance only!) --}}
@if (! empty($myAttendance))
<div class="grid">
  <div class="card stat-card">
    <div class="stat-label">My status today</div>
    <div class="stat" style="color:{{ $myAttendance['today_status'] === 'present' ? 'var(--ok)' : (in_array($myAttendance['today_status'], ['late', 'holiday'], true) ? 'var(--warn)' : 'var(--bad)') }}">
      {{ ucfirst($myAttendance['today_status']) }}
    </div>
    <div class="mute num">
      In: {{ $myAttendance['today_in'] ?? '-' }} &middot; Out: {{ $myAttendance['today_out'] ?? '-' }}
    </div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">My attended days ({{ $myAttendance['month_label'] }})</div>
    <div class="stat num" style="color:var(--ok)">{{ $myAttendance['month_attended'] }}</div>
    <div class="mute num">On time: {{ $myAttendance['month_present'] }} &middot; Late: {{ $myAttendance['month_late'] }}</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">My late days ({{ $myAttendance['month_label'] }})</div>
    <div class="stat num" style="color:var(--warn)">{{ $myAttendance['month_late'] }}</div>
    <div class="mute">This month</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">My absent days ({{ $myAttendance['month_label'] }})</div>
    <div class="stat num" style="color:{{ $myAttendance['month_absent'] > 0 ? 'var(--bad)' : 'var(--ink)' }}">{{ $myAttendance['month_absent'] }}</div>
    <div class="mute">Past working days this month</div>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <div>
      <h2>My Recent Attendance</h2>
      <p class="mute" style="margin-top:.15rem">Your personal check-in and check-out times (last 10 days)</p>
    </div>
    @if (Route::has('attendance.mine'))
      <a class="btn sec sm" href="{{ route('attendance.mine') }}">Full monthly history &rarr;</a>
    @endif
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Date</th><th>Day</th><th>Status</th><th>Check-In</th><th>Check-Out</th></tr></thead>
      <tbody>
      @forelse ($myAttendance['recent_days'] as $dRow)
        <tr>
          <td class="num"><strong>{{ $dRow['date'] }}</strong></td>
          <td>{{ $dRow['day'] }}</td>
          <td>
            <span class="tag {{ $dRow['status'] === 'present' ? 'ok' : (in_array($dRow['status'], ['late', 'holiday'], true) ? 'warn' : 'bad') }}">
              {{ ucfirst($dRow['status']) }}{{ $dRow['holiday_title'] ? ' · ' . $dRow['holiday_title'] : '' }}
            </span>
          </td>
          <td class="num"><strong>{{ $dRow['check_in'] ?? '-' }}</strong></td>
          <td class="num">{{ $dRow['check_out'] ?? '-' }}</td>
        </tr>
      @empty
        <tr><td colspan="5" class="mute">No attendance days recorded yet.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endif

{{-- Live Fee & Billing Overview (Principal, Super Admin, Accountant) — Clickable Drill-Down Cards --}}
@if ($canSeeFees && $feeStats)
@php
  $dashMonthStart = now()->startOfMonth()->toDateString();
  $dashMonthEnd = now()->endOfMonth()->toDateString();
@endphp
<div class="grid">
  <a class="card stat-card" href="{{ route('fees.collection', ['from' => $todayDate, 'to' => $todayDate]) }}" style="text-decoration:none;color:inherit;display:block">
    <div class="stat-label">Collected today</div>
    <div class="stat">৳ {{ number_format($feeStats['today_amount'], 2) }}</div>
    <div class="mute num">{{ $feeStats['today_count'] }} payment(s) today &middot; View details &rarr;</div>
  </a>
  <a class="card stat-card" href="{{ route('fees.collection', ['from' => $dashMonthStart, 'to' => $dashMonthEnd]) }}" style="text-decoration:none;color:inherit;display:block">
    <div class="stat-label">This month ({{ $feeStats['month_label'] }})</div>
    <div class="stat">৳ {{ number_format($feeStats['month_amount'], 2) }}</div>
    <div class="mute num">{{ $feeStats['month_count'] }} payment(s) this month &middot; View details &rarr;</div>
  </a>
  <a class="card stat-card" href="{{ route('fees.dues') }}" style="text-decoration:none;color:inherit;display:block">
    <div class="stat-label">Current dues</div>
    <div class="stat" style="color:var(--bad)">৳ {{ number_format($feeStats['due_amount'], 2) }}</div>
    <div class="mute num">{{ $feeStats['due_students'] }} student(s) &middot; Overdue ৳ {{ number_format($feeStats['overdue_amount'], 2) }} &rarr;</div>
  </a>
  <a class="card stat-card" href="{{ route('fees.collection') }}" style="text-decoration:none;color:inherit;display:block">
    <div class="stat-label">Total collected overall</div>
    <div class="stat">৳ {{ number_format($feeStats['total_amount'], 2) }}</div>
    <div class="mute num">{{ $feeStats['total_count'] }} payment(s) total &middot; View all &rarr;</div>
  </a>
</div>
@endif

{{-- Attendance & People Overview (Leadership & Accountant only) — Clickable Drill-Down Cards --}}
@if (! empty($showSchoolOverview))
<div class="grid">
  <a class="card stat-card" href="{{ route('students.index', ['status' => 'active']) }}" style="text-decoration:none;color:inherit;display:block">
    <div class="stat-label">Active students</div>
    <div class="stat">{{ $students }}</div>
    <div class="mute num">Attended today: {{ $presentToday }} ({{ $students > 0 ? round(($presentToday / $students) * 100) : 0 }}%) &rarr;</div>
  </a>
  <a class="card stat-card" href="{{ route('attendance.visual', ['date' => $todayDate]) }}" style="text-decoration:none;color:inherit;display:block">
    <div class="stat-label">Present today (students)</div>
    <div class="stat" style="color:var(--ok)">{{ $presentToday }}</div>
    <div class="mute num">On time: {{ $onTimeToday }} &middot; Late: {{ $lateToday }} &rarr;</div>
  </a>
  <a class="card stat-card" href="{{ route('attendance.visual', ['date' => $todayDate]) }}" style="text-decoration:none;color:inherit;display:block">
    <div class="stat-label">{{ $todayHoliday ? 'Holiday today' : 'Absent today (students)' }}</div>
    <div class="stat" style="color:{{ $todayHoliday ? 'var(--warn)' : ($absentToday > 0 ? 'var(--warn)' : 'var(--ink)') }}">{{ $todayHoliday ? 'Off' : $absentToday }}</div>
    <div class="mute num">{{ $todayHoliday ? $todayHoliday['title'] : "Out of {$students} active students" }} &rarr;</div>
  </a>
  <a class="card stat-card" href="{{ $dashIsLead ? route('attendance.teachers.monthly') : route('teachers.index') }}" style="text-decoration:none;color:inherit;display:block">
    <div class="stat-label">Active teachers &amp; staff</div>
    <div class="stat">{{ $teachers }}</div>
    @if ($teacherAttStats)
      <div class="mute num">Present today: {{ $teacherAttStats['attended'] }}/{{ $teacherAttStats['total'] }} &middot; Monthly history &rarr;</div>
    @elseif ($teacherHierarchy)
      <div class="mute num">Head: {{ $teacherHierarchy['head'] }} &middot; Class: {{ $teacherHierarchy['class_teachers'] }} &middot; Subject: {{ $teacherHierarchy['subject_teachers'] }} &rarr;</div>
    @endif
  </a>
</div>
@endif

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

{{-- Teacher & Staff Attendance Summary Today --}}
@if ($teacherAttStats)
<div class="card">
  <div class="card-header">
    <div>
      <h2>Teacher &amp; Staff Attendance Today</h2>
      <p class="mute" style="margin-top:.15rem">
        Present: <strong class="num">{{ $teacherAttStats['attended'] }}/{{ $teacherAttStats['total'] }}</strong>
        (On time: {{ $teacherAttStats['present'] }} &middot; Late: {{ $teacherAttStats['late'] }}) &middot;
        Absent: <strong class="num">{{ $teacherAttStats['absent'] }}</strong>
      </p>
    </div>
    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
      <span class="tag ok num">Present: {{ $teacherAttStats['attended'] }}</span>
      <span class="tag {{ $teacherAttStats['absent'] > 0 ? 'bad' : '' }} num">Absent: {{ $teacherAttStats['absent'] }}</span>
      @if ($dashIsLead && Route::has('attendance.teachers.monthly'))
        <a class="btn sec sm" href="{{ route('attendance.teachers.monthly') }}">Monthly history &rarr;</a>
      @endif
      @can('attendance.view')
        <a class="btn sec sm" href="{{ route('attendance.report') }}">Full report &rarr;</a>
      @endcan
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Name</th><th>Role</th><th>Status</th><th>In</th><th>Out</th></tr></thead>
      <tbody>
      @forelse ($teacherAttendance as $tRow)
        <tr>
          <td><a class="uid" href="{{ route('teachers.show', $tRow['teacher']->uid) }}#attendance-history">{{ $tRow['teacher']->uid }}</a></td>
          <td><strong><a href="{{ route('teachers.show', $tRow['teacher']->uid) }}#attendance-history" style="color:inherit;text-decoration:none">{{ $tRow['teacher']->user->name ?? '-' }}</a></strong></td>
          <td><span class="tag">{{ $tRow['role'] }}</span></td>
          <td>
            <span class="tag {{ $tRow['status'] === 'present' ? 'ok' : (in_array($tRow['status'], ['late', 'holiday'], true) ? 'warn' : 'bad') }}">
              {{ ucfirst($tRow['status']) }}
            </span>
          </td>
          <td class="num">{{ $tRow['check_in'] ?? '-' }}</td>
          <td class="num">{{ $tRow['check_out'] ?? '-' }}</td>
        </tr>
      @empty
        <tr><td colspan="6" class="mute">No active teachers or staff yet.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endif

{{-- Class-wise Student Attendance Today --}}
@if ($classAttendance->isNotEmpty() || $dashIsLead)
<div class="card">
  <div class="card-header">
    <h2>{{ $dashIsLead ? 'Class-wise attendance today' : 'My assigned class attendance today' }}</h2>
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
@endif

@foreach (glob(resource_path('views/widgets/*.blade.php')) ?: [] as $widgetFile)
  @include('widgets.' . basename($widgetFile, '.blade.php'))
@endforeach
@endsection
