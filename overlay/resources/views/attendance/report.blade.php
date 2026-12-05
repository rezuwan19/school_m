@extends('layout')
@section('title', 'Attendance report')
@section('content')
<div class="page-head">
  <div>
    <h1>Attendance report</h1>
    <p class="page-head-sub">Daily student and staff attendance logs by section.</p>
  </div>
  @if (auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']))
    <a class="btn sec" href="{{ route('attendance.visual', ['date' => $date]) }}">Visual attendance</a>
  @endif
</div>

@if (! empty($holiday))
<div class="ok" style="background:var(--warn-soft);border-color:rgba(178,80,0,0.28);color:var(--warn)">
  <span><strong>Holiday — {{ $holiday['title'] }}</strong> (no attendance required).</span>
  <span class="tag warn">{{ ucfirst($holiday['kind']) }}</span>
</div>
@endif

<form method="get" class="card row">
  <div><label>Section</label><select name="section_id" style="width:100%">@foreach ($sections as $s)<option value="{{ $s->id }}" @selected($section && $section->id === $s->id)>{{ $s->label() }}</option>@endforeach</select></div>
  <div><label>Date</label><input type="date" name="date" value="{{ $date }}" style="width:100%"></div>
  <div class="fit"><button>Show</button></div>
</form>

<div class="card">
  <div class="card-header">
    <h2>{{ $section?->label() ?? 'No section' }} — <span class="num">{{ $date }}</span></h2>
    @if ($rows)
      <div style="display:flex;flex-wrap:wrap;gap:.4rem">
        <span class="tag ok num">Present: {{ collect($rows)->where('status', 'present')->count() }}</span>
        <span class="tag warn num">Late: {{ collect($rows)->where('status', 'late')->count() }}</span>
        @if (! empty($holiday))
          <span class="tag warn num">Holiday: {{ collect($rows)->where('status', 'holiday')->count() }}</span>
        @else
          <span class="tag bad num">Absent: {{ collect($rows)->where('status', 'absent')->count() }}</span>
        @endif
      </div>
    @endif
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Roll</th><th>ID</th><th>Name</th><th>Status</th><th>In</th><th>Out</th>@if (! empty($canMarkSection))<th></th>@endif</tr></thead>
      <tbody>
      @forelse ($rows as $r)
        <tr>
          <td class="num">{{ $r['enrollment']->roll_no }}</td>
          <td><span class="uid">{{ $r['student']->uid }}</span></td>
          <td><strong>{{ $r['student']->name }}</strong></td>
          <td><span class="tag {{ $r['status'] === 'present' ? 'ok' : (in_array($r['status'], ['late', 'holiday'], true) ? 'warn' : 'bad') }}">{{ $r['status'] }}</span></td>
          <td class="num">{{ \App\Support\SchoolTime::fmt($r['check_in']) }}</td>
          <td class="num">{{ \App\Support\SchoolTime::fmt($r['check_out']) }}</td>
          @if (! empty($canMarkSection))
            <td style="text-align:right">
              @if (! $r['check_in'])
                <form method="post" action="{{ route('attendance.student_mark') }}" class="inline">@csrf
                  <input type="hidden" name="student_id" value="{{ $r['student']->id }}">
                  <input type="hidden" name="date" value="{{ $date }}">
                  <button class="sec sm">Mark present</button>
                </form>
              @elseif (! $r['check_out'])
                <form method="post" action="{{ route('attendance.student_mark') }}" class="inline">@csrf
                  <input type="hidden" name="student_id" value="{{ $r['student']->id }}">
                  <input type="hidden" name="date" value="{{ $date }}">
                  <button class="ghost sm">Check out</button>
                </form>
              @endif
            </td>
          @endif
        </tr>
      @empty
        <tr><td colspan="{{ ! empty($canMarkSection) ? 7 : 6 }}" class="mute">No students.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

@if ($teachers->isNotEmpty())
<div class="card">
  <h2>Teacher attendance — <span class="num">{{ $date }}</span></h2>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Name</th><th>Status</th><th>In</th><th>Out</th></tr></thead>
      <tbody>
      @foreach ($teachers as $row)
        @php($tStatus = $row['rec']?->status ?? (! empty($holiday) ? 'holiday' : 'absent'))
        <tr>
          <td><span class="uid">{{ $row['teacher']->uid }}</span></td>
          <td><strong>{{ $row['teacher']->user->name ?? '-' }}</strong></td>
          <td><span class="tag {{ $tStatus === 'present' ? 'ok' : (in_array($tStatus, ['late', 'holiday'], true) ? 'warn' : 'bad') }}">{{ $tStatus }}</span></td>
          <td class="num">{{ $row['rec']?->check_in_at ? \App\Support\SchoolTime::fmt($row['rec']->check_in_at) : '-' }}</td>
          <td class="num">{{ $row['rec']?->check_out_at ? \App\Support\SchoolTime::fmt($row['rec']->check_out_at) : '-' }}</td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
</div>
@endif
@endsection
