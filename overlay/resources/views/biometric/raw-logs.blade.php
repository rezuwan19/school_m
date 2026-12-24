@extends('layout')
@section('title', 'Biometric Raw Punch Logs')
@section('content')
<div class="page-head">
  <div>
    <h1>Biometric Raw Punch Logs &amp; Recalculation</h1>
    <p class="page-head-sub">Immutable audit trail of all ZKTeco ATTLOG punches with linked attendance records and safe date-range recalculation.</p>
  </div>
</div>

@include('biometric._subnav')

<div class="card" style="margin-bottom:1rem">
  <div class="card-header">
    <div>
      <span class="eyebrow">Reprocessing Engine</span>
      <h2>Recalculate Attendance from Raw Punches</h2>
    </div>
  </div>
  <form method="post" action="{{ route('admin.biometric.raw_logs.recalculate') }}" class="row">
    @csrf
    <div>
      <label for="rec_teacher">Teacher (optional)</label>
      <select id="rec_teacher" name="teacher_id" style="width:100%">
        <option value="">All Active Teachers</option>
        @foreach ($teachers as $t)
          <option value="{{ $t->id }}">{{ $t->user->name ?? $t->employee_no }} ({{ $t->employee_no }})</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="rec_from">From Date *</label>
      <input id="rec_from" type="date" name="from_date" value="{{ old('from_date', date('Y-m-d')) }}" required style="width:100%">
    </div>
    <div>
      <label for="rec_to">To Date *</label>
      <input id="rec_to" type="date" name="to_date" value="{{ old('to_date', date('Y-m-d')) }}" required style="width:100%">
    </div>
    <div style="display:flex;align-items:center;padding-top:1.3rem">
      <label class="check-label">
        <input type="checkbox" name="force" value="1">
        <span>Force overwrite manual edits</span>
      </label>
    </div>
    <div class="fit" style="align-self:end">
      <button type="submit">Recalculate Attendance</button>
    </div>
  </form>
</div>

<div class="card">
  <div class="card-header">
    <h2>Raw Punch Audit Log</h2>
  </div>
  <form method="get" action="{{ route('admin.biometric.raw_logs.index') }}" class="row" style="margin-bottom:.85rem;gap:.45rem">
    <div>
      <select name="teacher_id" style="width:100%">
        <option value="">All Teachers</option>
        @foreach ($teachers as $t)
          <option value="{{ $t->id }}" @selected(($filters['teacher_id'] ?? '') == $t->id)>{{ $t->user->name ?? $t->employee_no }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <input name="device_user_id" value="{{ $filters['device_user_id'] ?? '' }}" placeholder="Device PIN" style="width:100%">
    </div>
    <div>
      <select name="biometric_device_id" style="width:100%">
        <option value="">All Devices</option>
        @foreach ($devices as $d)
          <option value="{{ $d->id }}" @selected(($filters['biometric_device_id'] ?? '') == $d->id)>{{ $d->name }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <input type="date" name="from_date" value="{{ $filters['from_date'] ?? '' }}" style="width:100%" title="From date">
    </div>
    <div>
      <input type="date" name="to_date" value="{{ $filters['to_date'] ?? '' }}" style="width:100%" title="To date">
    </div>
    <div>
      <select name="punch_state" style="width:100%">
        <option value="">All States (0-5)</option>
        @foreach ($stateLabels as $sk => $sl)
          <option value="{{ $sk }}" @selected(($filters['punch_state'] ?? '') === (string) $sk)>{{ $sl }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <select name="processing_status" style="width:100%">
        <option value="">All Statuses</option>
        @foreach ($statusOptions as $stKey => $stLabel)
          <option value="{{ $stKey }}" @selected(($filters['processing_status'] ?? '') === $stKey)>{{ $stLabel }}</option>
        @endforeach
      </select>
    </div>
    <div class="fit">
      <button type="submit" class="sec">Filter</button>
    </div>
  </form>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Punched At</th>
          <th>Device</th>
          <th>PIN</th>
          <th>Teacher</th>
          <th>State</th>
          <th>Status</th>
          <th>Linked Attendance</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($logs as $log)
          <tr>
            <td class="num" style="font-size:.82rem">{{ \App\Support\SchoolTime::fmtDateTime($log->punched_at, true) }}</td>
            <td style="font-size:.82rem">{{ $log->device->name ?? $log->serial_number }}</td>
            <td><span class="uid">{{ $log->device_user_id }}</span></td>
            <td>
              @if ($log->teacher)
                <strong>{{ $log->teacher->user->name ?? $log->teacher->employee_no }}</strong>
              @else
                <span class="tag warn">Unmapped</span>
              @endif
            </td>
            <td style="font-size:.82rem">{{ $stateLabels[$log->punch_state] ?? ($log->punch_state ?? 'unspecified') }}</td>
            <td>
              <span class="tag {{ $log->processing_status === 'processed' ? 'ok' : ($log->processing_status === 'unmapped_user' ? 'warn' : 'bad') }}">{{ $log->processing_status }}</span>
            </td>
            <td style="font-size:.8rem">
              @if ($log->attendance)
                <span class="tag">#{{ $log->attendance->id }} · {{ $log->attendance->status }}</span>
              @else
                <span class="mute">-</span>
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="7" class="mute">No raw biometric punches found matching your filters.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>

  @if ($logs->hasPages())
    <div style="margin-top:.75rem">{{ $logs->links() }}</div>
  @endif
</div>
@endsection
