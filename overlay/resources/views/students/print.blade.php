<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Student Directory Report</title>
<style>
  body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", system-ui, sans-serif; color: #1d1d1f; margin: 18px; font-size: 12px; }
  .toolbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; padding-bottom: 10px; border-bottom: 1px solid #d2d2d7; }
  .btn { background: #0071e3; color: #fff; border: 0; border-radius: 999px; padding: 7px 16px; font-weight: 600; cursor: pointer; }
  h1 { font-size: 18px; margin: 0 0 3px; }
  .sub { color: #6e6e73; font-size: 11px; }
  table { width: 100%; border-collapse: collapse; margin-top: 10px; }
  th, td { border: 1px solid #d2d2d7; padding: 6px 8px; text-align: left; vertical-align: top; }
  th { background: #f5f5f7; font-weight: 600; }
  @media print { .noprint { display: none !important; } body { margin: 0; } }
</style>
</head>
<body>
<div class="toolbar">
  <div>
    <h1>{{ \App\Models\Setting::get('school.name', 'School SMS') }} — Student Directory</h1>
    <div class="sub">Generated on {{ now()->format('Y-m-d H:i') }} &middot; Total records: {{ $students->count() }}</div>
  </div>
  <button class="btn noprint" onclick="window.print()">Print / Save as PDF</button>
</div>

<table>
  <thead>
    <tr>
      <th>ID</th>
      <th>Admission No</th>
      <th>Full Name</th>
      <th>Class / Section / Roll</th>
      <th>Religion</th>
      <th>Blood</th>
      @if ($canSensitive)<th>Birth Cert. No</th>@endif
      <th>Guardian &amp; Phone</th>
      <th>Status</th>
      <th>Verification</th>
    </tr>
  </thead>
  <tbody>
  @forelse ($students as $s)
    @php($e = $s->currentEnrollment())
    <tr>
      <td><strong>{{ $s->uid }}</strong></td>
      <td>{{ $s->admission_no ?? '-' }}</td>
      <td>{{ $s->name }} @if ($s->name_bn)<br><small>{{ $s->name_bn }}</small>@endif</td>
      <td>{{ $e ? $e->label() . ' (' . $e->academicYear->name . ')' : 'Draft / Unenrolled' }}</td>
      <td>{{ $s->religion ?? '-' }}</td>
      <td>{{ $s->blood_group ?? '-' }}</td>
      @if ($canSensitive)<td>{{ $s->birth_certificate_no ?? '-' }}</td>@endif
      <td>{{ $s->guardian_name ?: ($s->father_name ?? '-') }}<br>{{ $s->guardian_phone ?? '-' }}</td>
      <td>{{ $s->statusLabel() }}</td>
      <td>{{ $s->registrationStatusLabel() }}</td>
    </tr>
  @empty
    <tr><td colspan="{{ $canSensitive ? 10 : 9 }}">No students found.</td></tr>
  @endforelse
  </tbody>
</table>
</body>
</html>
