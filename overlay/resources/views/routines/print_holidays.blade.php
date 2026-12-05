<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Holiday Calendar {{ $calYear }} — {{ $school }}</title>
<style>
  body{font-family:system-ui,-apple-system,sans-serif;margin:0;padding:1.5rem;background:#f4f6f8;color:#111}
  .toolbar{max-width:820px;margin:0 auto 1rem;display:flex;justify-content:space-between}
  .btn{padding:.45rem .9rem;border-radius:8px;border:1px solid #cbd5e1;background:#0f172a;color:#fff;cursor:pointer;text-decoration:none;font-size:.9rem}
  .btn.sec{background:#fff;color:#0f172a}
  .sheet{max-width:820px;margin:0 auto;background:#fff;border:1px solid #cbd5e1;border-radius:12px;padding:1.5rem}
  h1{margin:0;font-size:1.35rem}
  .sub{color:#475569;margin:.25rem 0 1rem}
  table{width:100%;border-collapse:collapse;font-size:.9rem}
  th,td{border:1px solid #cbd5e1;padding:.5rem .65rem;text-align:left}
  th{background:#f8fafc}
  @media print { .toolbar{display:none} body{background:#fff;padding:0} .sheet{border:none} }
</style>
</head>
<body>
<div class="toolbar">
  <a class="btn sec" href="{{ route('routines.index', ['tab' => 'holidays', 'cal_year' => $calYear]) }}">&larr; Back</a>
  <button class="btn" onclick="window.print()">Print Calendar</button>
</div>
<div class="sheet">
  <h1>{{ $school }} — Annual Holiday Calendar ({{ $calYear }})</h1>
  <div class="sub">Weekly Off-Days: <strong>{{ implode(', ', $weeklyDays) ?: 'None' }}</strong></div>
  <table>
    <thead>
      <tr><th>Date</th><th>Day</th><th>Holiday / Vacation Title</th><th>Category</th></tr>
    </thead>
    <tbody>
    @forelse ($holidays as $h)
      <tr>
        <td>{{ $h->holiday_date->format('Y-m-d') }}</td>
        <td>{{ $h->holiday_date->format('l') }}</td>
        <td><strong>{{ $h->title }}</strong></td>
        <td>{{ $holidayTypes[$h->type] ?? ucfirst($h->type) }}</td>
      </tr>
    @empty
      <tr><td colspan="4">No holidays scheduled for {{ $calYear }}.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>
</body>
</html>
