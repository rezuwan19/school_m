<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Class Routine — {{ $school }}</title>
<style>
  body{font-family:system-ui,-apple-system,sans-serif;margin:0;padding:1.5rem;background:#f4f6f8;color:#111}
  .toolbar{max-width:960px;margin:0 auto 1rem;display:flex;justify-content:space-between}
  .btn{padding:.45rem .9rem;border-radius:8px;border:1px solid #cbd5e1;background:#0f172a;color:#fff;cursor:pointer;text-decoration:none;font-size:.9rem}
  .btn.sec{background:#fff;color:#0f172a}
  .sheet{max-width:960px;margin:0 auto;background:#fff;border:1px solid #cbd5e1;border-radius:12px;padding:1.5rem}
  h1{margin:0;font-size:1.35rem}
  .sub{color:#475569;margin:.2rem 0 1rem}
  table{width:100%;border-collapse:collapse;font-size:.88rem}
  th,td{border:1px solid #cbd5e1;padding:.5rem .6rem;text-align:left;vertical-align:top}
  th{background:#f8fafc;width:130px}
  .slot{display:inline-block;border:1px solid #e2e8f0;border-radius:6px;padding:.35rem .55rem;margin:.2rem .3rem .2rem 0;background:#f8fafc}
  @media print { .toolbar{display:none} body{background:#fff;padding:0} .sheet{border:none} }
</style>
</head>
<body>
<div class="toolbar">
  <a class="btn sec" href="{{ route('routines.index', ['tab' => 'class']) }}">&larr; Back</a>
  <button class="btn" onclick="window.print()">Print Routine</button>
</div>
<div class="sheet">
  <h1>{{ $school }} — Weekly Class Routine ({{ $year?->name }})</h1>
  <div class="sub">
    @if ($viewMode === 'teacher')
      Teacher: <strong>{{ $teacher?->user?->name ?? '-' }}</strong>
    @else
      Class &amp; Section: <strong>{{ $section?->label() ?? '-' }}</strong>
    @endif
  </div>
  <table>
    <tbody>
    @foreach ($weekdays as $dKey => $dLabel)
      @php($dayItems = $slots->get($dKey, collect()))
      <tr>
        <th>{{ $dLabel }}</th>
        <td>
          @forelse ($dayItems as $s)
            <div class="slot">
              <strong>P{{ $s->period_no }} ({{ \App\Support\SchoolTime::fmt($s->start_time) }}–{{ \App\Support\SchoolTime::fmt($s->end_time) }})</strong><br>
              {{ $s->displayTitle() }}<br>
              <span style="color:#475569;font-size:.8rem">
                {{ $viewMode === 'teacher' ? ($s->section?->label() ?? '-') : ($s->teacher?->user?->name ?? '-') }}
                @if ($s->room_no) · Rm {{ $s->room_no }} @endif
              </span>
            </div>
          @empty
            <span style="color:#94a3b8">—</span>
          @endforelse
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
</div>
</body>
</html>
