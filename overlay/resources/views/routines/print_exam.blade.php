<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Exam Routine — {{ $exam->name }}</title>
<style>
  body{font-family:system-ui,-apple-system,sans-serif;margin:0;padding:1.5rem;background:#f4f6f8;color:#111}
  .toolbar{max-width:860px;margin:0 auto 1rem;display:flex;justify-content:space-between}
  .btn{padding:.45rem .9rem;border-radius:8px;border:1px solid #cbd5e1;background:#0f172a;color:#fff;cursor:pointer;text-decoration:none;font-size:.9rem}
  .btn.sec{background:#fff;color:#0f172a}
  .sheet{max-width:860px;margin:0 auto;background:#fff;border:1px solid #cbd5e1;border-radius:12px;padding:1.5rem}
  h1{margin:0;font-size:1.35rem}
  .sub{color:#475569;margin:.2rem 0 1rem}
  table{width:100%;border-collapse:collapse;font-size:.9rem}
  th,td{border:1px solid #cbd5e1;padding:.55rem .65rem;text-align:left}
  th{background:#f8fafc}
  @media print { .toolbar{display:none} body{background:#fff;padding:0} .sheet{border:none} }
</style>
</head>
<body>
<div class="toolbar">
  <a class="btn sec" href="{{ route('routines.index', ['tab' => 'exam', 'exam_id' => $exam->id, 'school_class_id' => $schoolClass->id]) }}">&larr; Back</a>
  <button class="btn" onclick="window.print()">Print Exam Routine</button>
</div>
<div class="sheet">
  <h1>{{ $school }}</h1>
  <div class="sub"><strong>{{ $exam->name }}</strong> — Exam Schedule for <strong>{{ $schoolClass->name }}</strong></div>
  <table>
    <thead>
      <tr><th>Date</th><th>Day</th><th>Time</th><th>Subject / Paper</th><th>Room</th><th>Instructions</th></tr>
    </thead>
    <tbody>
    @forelse ($slots as $s)
      <tr>
        <td>{{ $s->exam_date->format('Y-m-d') }}</td>
        <td>{{ $s->exam_date->format('l') }}</td>
        <td>{{ \App\Support\SchoolTime::fmt($s->start_time) }} – {{ \App\Support\SchoolTime::fmt($s->end_time) }}</td>
        <td><strong>{{ $s->displaySubject() }}</strong></td>
        <td>{{ $s->room_no ?: '-' }}</td>
        <td>{{ $s->instructions ?: '-' }}</td>
      </tr>
    @empty
      <tr><td colspan="6">No exam schedule entries.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>
</body>
</html>
