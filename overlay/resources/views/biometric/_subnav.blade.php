<div class="card inset-panel" style="margin-bottom:1rem;padding:.55rem .8rem;display:flex;flex-wrap:wrap;gap:.45rem;align-items:center">
  <span class="eyebrow" style="margin-right:.35rem">Biometric &amp; Attendance</span>
  <a class="btn {{ request()->routeIs('admin.biometric.devices.*') ? '' : 'sec' }} sm" href="{{ route('admin.biometric.devices.index') }}">Devices &amp; Logs</a>
  <a class="btn {{ request()->routeIs('admin.biometric.mappings.*') ? '' : 'sec' }} sm" href="{{ route('admin.biometric.mappings.index') }}">Teacher PINs</a>
  <a class="btn {{ request()->routeIs('admin.attendance.shifts.*') ? '' : 'sec' }} sm" href="{{ route('admin.attendance.shifts.index') }}">Shifts</a>
  <a class="btn {{ request()->routeIs('admin.attendance.leaves.*') ? '' : 'sec' }} sm" href="{{ route('admin.attendance.leaves.index') }}">Teacher Leaves</a>
  <a class="btn {{ request()->routeIs('admin.biometric.raw_logs.*') ? '' : 'sec' }} sm" href="{{ route('admin.biometric.raw_logs.index') }}">Raw Punches &amp; Recalculate</a>
  <a class="btn sec sm" href="{{ route('settings.edit') }}#biometric-settings">Global Rules &rarr;</a>
</div>
