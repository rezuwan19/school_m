<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Admit Card — {{ $student->name }}</title>
<style>
  body{font-family:system-ui,-apple-system,sans-serif;margin:0;padding:1.5rem;background:#f4f6f8;color:#111}
  .toolbar{max-width:720px;margin:0 auto 1rem;display:flex;justify-content:space-between;align-items:center}
  .btn{padding:.45rem .9rem;border-radius:8px;border:1px solid #cbd5e1;background:#0f172a;color:#fff;cursor:pointer;text-decoration:none;font-size:.9rem}
  .btn.sec{background:#fff;color:#0f172a}
  .admit-card{max-width:720px;margin:0 auto;background:#fff;border:2px solid #0f172a;border-radius:12px;padding:1.5rem 1.75rem}
  .head{display:flex;justify-content:space-between;align-items:center;border-bottom:2px solid #e2e8f0;padding-bottom:.85rem;margin-bottom:1rem}
  .school{font-size:1.35rem;font-weight:800}
  .exam{font-size:1.05rem;font-weight:600;color:#334155;margin-top:.2rem}
  .badge{display:inline-block;padding:.25rem .6rem;border-radius:999px;font-size:.78rem;font-weight:600;background:#dcfce7;color:#166534}
  .body{display:flex;gap:1.25rem;align-items:flex-start}
  .photo{width:110px;height:130px;object-fit:cover;border:1px solid #cbd5e1;border-radius:8px;background:#f8fafc;display:flex;align-items:center;justify-content:center;font-size:.78rem;color:#64748b}
  .grid{flex:1;display:grid;grid-template-columns:1fr 1fr;gap:.55rem .9rem;font-size:.92rem}
  .lbl{color:#64748b;font-size:.78rem}
  .val{font-weight:600}
  .foot{margin-top:2rem;display:flex;justify-content:space-between;align-items:flex-end;font-size:.82rem;color:#475569}
  .sig{border-top:1px solid #334155;padding-top:.3rem;min-width:160px;text-align:center}
  @media print { .toolbar{display:none} body{background:#fff;padding:0} .admit-card{border:2px solid #000} }
</style>
</head>
<body>
<div class="toolbar">
  <a class="btn sec" href="{{ route('admit_cards.index', ['exam_id' => $exam->id]) }}">&larr; Back to Admit Cards</a>
  <button class="btn" onclick="window.print()">Print Admit Card</button>
</div>

<div class="admit-card">
  <div class="head">
    <div>
      <div class="school">{{ $school }}</div>
      <div class="exam">ADMIT CARD — {{ $exam->name }}</div>
    </div>
    <span class="badge">
      {{ $eligibility['reason'] === 'override_approved' ? 'Approved (Special Permission)' : 'Dues Cleared' }}
    </span>
  </div>

  <div class="body">
    @if ($photoUrl)
      <img class="photo" src="{{ $photoUrl }}" alt="{{ $student->name }}">
    @else
      <div class="photo">No Photo</div>
    @endif

    <div class="grid">
      <div><div class="lbl">Student Name</div><div class="val">{{ $student->name }}</div></div>
      <div><div class="lbl">Permanent ID</div><div class="val">{{ $student->uid }}</div></div>
      <div><div class="lbl">Class &amp; Section</div><div class="val">{{ $enrollment?->section?->label() ?? '-' }}</div></div>
      <div><div class="lbl">Roll No</div><div class="val">{{ $enrollment?->roll_no ?? '-' }}</div></div>
      <div><div class="lbl">Academic Year</div><div class="val">{{ $enrollment?->academicYear?->name ?? '-' }}</div></div>
      <div><div class="lbl">Guardian</div><div class="val">{{ $student->guardian_name ?: $student->father_name ?: '-' }}</div></div>
    </div>
  </div>

  @if (isset($examRoutine) && $examRoutine->isNotEmpty())
    <div style="margin-top:1.25rem;border-top:1px solid #e2e8f0;padding-top:.85rem">
      <div style="font-weight:700;font-size:.88rem;margin-bottom:.45rem">Exam Routine ({{ $enrollment?->section?->schoolClass?->name }})</div>
      <table style="width:100%;border-collapse:collapse;font-size:.82rem">
        <thead>
          <tr style="background:#f8fafc">
            <th style="border:1px solid #cbd5e1;padding:.35rem .5rem;text-align:left">Date</th>
            <th style="border:1px solid #cbd5e1;padding:.35rem .5rem;text-align:left">Day</th>
            <th style="border:1px solid #cbd5e1;padding:.35rem .5rem;text-align:left">Time</th>
            <th style="border:1px solid #cbd5e1;padding:.35rem .5rem;text-align:left">Subject / Paper</th>
            <th style="border:1px solid #cbd5e1;padding:.35rem .5rem;text-align:left">Room</th>
          </tr>
        </thead>
        <tbody>
        @foreach ($examRoutine as $er)
          <tr>
            <td style="border:1px solid #cbd5e1;padding:.35rem .5rem">{{ $er->exam_date->format('Y-m-d') }}</td>
            <td style="border:1px solid #cbd5e1;padding:.35rem .5rem">{{ $er->exam_date->format('D') }}</td>
            <td style="border:1px solid #cbd5e1;padding:.35rem .5rem">{{ \App\Support\SchoolTime::fmt($er->start_time) }}–{{ \App\Support\SchoolTime::fmt($er->end_time) }}</td>
            <td style="border:1px solid #cbd5e1;padding:.35rem .5rem"><strong>{{ $er->displaySubject() }}</strong></td>
            <td style="border:1px solid #cbd5e1;padding:.35rem .5rem">{{ $er->room_no ?: '-' }}</td>
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>
  @endif

  <div class="foot">
    <div>Issued: {{ now()->format('Y-m-d') }}</div>
    <div class="sig">Headmaster / Principal</div>
  </div>
</div>
</body>
</html>
