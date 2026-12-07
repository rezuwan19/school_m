@extends('layout')
@section('title', 'Routines & Calendar')
@section('content')
<div class="page-head">
  <div>
    <h1>Routines &amp; Academic Calendar</h1>
    <p class="page-head-sub">Manage weekly class timetables, exam schedules, and school &amp; mandatory government holidays.</p>
  </div>
  <div class="page-actions" style="display:flex;gap:.45rem;flex-wrap:wrap">
    <a class="btn {{ $tab === 'class' ? '' : 'sec' }} sm" href="{{ route('routines.index', ['tab' => 'class']) }}">Class Routine</a>
    <a class="btn {{ $tab === 'exam' ? '' : 'sec' }} sm" href="{{ route('routines.index', ['tab' => 'exam']) }}">Exam Routine</a>
    <a class="btn {{ $tab === 'holidays' ? '' : 'sec' }} sm" href="{{ route('routines.index', ['tab' => 'holidays']) }}">Holidays &amp; Govt. Calendar</a>
  </div>
</div>

{{-- ===================== TAB 1: CLASS ROUTINE ===================== --}}
@if ($tab === 'class')
  <form method="get" action="{{ route('routines.index') }}" class="card row">
    <input type="hidden" name="tab" value="class">
    <div>
      <label>Schedule View</label>
      <select name="view_mode" onchange="this.form.submit()" style="width:100%">
        <option value="section" @selected($viewMode === 'section')>By Class &amp; Section</option>
        <option value="teacher" @selected($viewMode === 'teacher')>By Teacher</option>
      </select>
    </div>
    @if ($viewMode === 'teacher')
      <div style="flex:2">
        <label>Teacher</label>
        <select name="teacher_id" style="width:100%">
          @foreach ($teachers as $t)
            <option value="{{ $t->id }}" @selected($selectedTeacher && $selectedTeacher->id === $t->id)>{{ $t->user->name ?? $t->uid }} ({{ $t->designation ?? 'Teacher' }})</option>
          @endforeach
        </select>
      </div>
    @else
      <div style="flex:2">
        <label>Class &amp; Section</label>
        <select name="section_id" style="width:100%">
          @foreach ($sections as $s)
            <option value="{{ $s->id }}" @selected($selectedSection && $selectedSection->id === $s->id)>{{ $s->label() }}</option>
          @endforeach
        </select>
      </div>
    @endif
    <div class="fit"><button>View Routine</button></div>
    @if (($viewMode === 'section' && $selectedSection) || ($viewMode === 'teacher' && $selectedTeacher))
      <div class="fit">
        <a class="btn sec" target="_blank" href="{{ route('routines.class.print', ['view_mode' => $viewMode, 'section_id' => $selectedSection?->id, 'teacher_id' => $selectedTeacher?->id]) }}">Print Routine</a>
      </div>
    @endif
  </form>

  @if ($canManage && $year && $selectedSection && $viewMode === 'section')
  <div class="card">
    <h2>Add Period — {{ $selectedSection->label() }} ({{ $year->name }})</h2>
    <form method="post" action="{{ route('routines.class.store') }}">
      @csrf
      <input type="hidden" name="section_id" value="{{ $selectedSection->id }}">
      <div class="grid grid-3">
        <div>
          <label>Day of Week *</label>
          <select name="day_of_week" required style="width:100%">
            @foreach ($weekdays as $dKey => $dLabel)
              <option value="{{ $dKey }}" @selected(old('day_of_week') === $dKey)>{{ $dLabel }}{{ in_array($dKey, $weeklyDays, true) ? ' (Weekly Off)' : '' }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label>Period No *</label>
          <input type="number" name="period_no" min="1" max="20" value="{{ old('period_no', 1) }}" required style="width:100%">
        </div>
        <div>
          <label>Slot Type *</label>
          <select name="slot_type" id="routineSlotType" required style="width:100%">
            @foreach (\App\Models\ClassRoutine::SLOT_TYPES as $sKey => $sLabel)
              <option value="{{ $sKey }}" @selected(old('slot_type', 'class') === $sKey)>{{ $sLabel }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label>Start Time *</label>
          <input type="time" name="start_time" value="{{ old('start_time', '08:30') }}" required style="width:100%">
        </div>
        <div>
          <label>End Time *</label>
          <input type="time" name="end_time" value="{{ old('end_time', '09:15') }}" required style="width:100%">
        </div>
        <div>
          <label>Subject</label>
          <select name="subject_id" style="width:100%">
            <option value="">-- Select Subject --</option>
            @foreach ($subjects as $sub)
              <option value="{{ $sub->id }}" @selected(old('subject_id') == $sub->id)>{{ $sub->name }} ({{ $sub->code }})</option>
            @endforeach
          </select>
        </div>
        <div>
          <label>Teacher</label>
          <select name="teacher_id" style="width:100%">
            <option value="">-- None / Optional --</option>
            @foreach ($teachers as $t)
              <option value="{{ $t->id }}" @selected(old('teacher_id') == $t->id)>{{ $t->user->name ?? $t->uid }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label>Room No</label>
          <input name="room_no" value="{{ old('room_no') }}" placeholder="e.g. Room 204" style="width:100%">
        </div>
        <div>
          <label>Custom Label (Break / Lab / Optional)</label>
          <input name="custom_label" value="{{ old('custom_label') }}" placeholder="e.g. Tiffin Break" style="width:100%">
        </div>
      </div>
      <div style="margin-top:.85rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem">
        <span class="mute" style="font-size:.8rem">Automatically checks teacher time conflicts across all sections.</span>
        <button type="submit">Add Period</button>
      </div>
    </form>

    <div class="divider"></div>
    <form method="post" action="{{ route('routines.class.copy_day') }}" class="row">
      @csrf
      <input type="hidden" name="section_id" value="{{ $selectedSection->id }}">
      <div>
        <label>Copy Routine From Day</label>
        <select name="from_day" style="width:100%">
          @foreach ($weekdays as $dKey => $dLabel)<option value="{{ $dKey }}">{{ $dLabel }}</option>@endforeach
        </select>
      </div>
      <div>
        <label>To Day</label>
        <select name="to_day" style="width:100%">
          @foreach ($weekdays as $dKey => $dLabel)<option value="{{ $dKey }}" @selected($dKey === 'mon')>{{ $dLabel }}</option>@endforeach
        </select>
      </div>
      <div class="fit"><button type="submit" class="sec">Copy Day Schedule</button></div>
    </form>
  </div>
  @endif

  <div class="card">
    <h2>
      Weekly Class Routine —
      @if ($viewMode === 'teacher')
        {{ $selectedTeacher?->user?->name ?? 'No Teacher' }}
      @else
        {{ $selectedSection?->label() ?? 'No Section' }}
      @endif
    </h2>

    @foreach ($weekdays as $dKey => $dLabel)
      @php($dayItems = $classSlots->get($dKey, collect()))
      <div class="inset-panel" style="margin-bottom:.75rem">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.45rem">
          <strong>{{ $dLabel }}</strong>
          @if (in_array($dKey, $weeklyDays, true))
            <span class="tag warn">Weekly Holiday</span>
          @else
            <span class="mute" style="font-size:.78rem">{{ $dayItems->count() }} period(s)</span>
          @endif
        </div>

        @if ($dayItems->isEmpty())
          <div class="mute" style="font-size:.82rem">No periods scheduled.</div>
        @else
          <div style="display:flex;flex-wrap:wrap;gap:.55rem">
            @foreach ($dayItems as $slot)
              <div style="border:1px solid var(--border);background:var(--surface);border-radius:10px;padding:.55rem .75rem;min-width:190px;flex:1;max-width:280px">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:.4rem">
                  <span class="tag {{ $slot->slot_type === 'break' ? 'warn' : 'ok' }}" style="font-size:.72rem">P{{ $slot->period_no }} · {{ \App\Support\SchoolTime::fmt($slot->start_time) }}–{{ \App\Support\SchoolTime::fmt($slot->end_time) }}</span>
                  @if ($canManage)
                    <form method="post" action="{{ route('routines.class.destroy', $slot->id) }}" class="inline">
                      @csrf @method('DELETE')
                      <button type="submit" class="ghost sm" style="padding:.1rem .35rem;color:var(--danger)" title="Remove">&times;</button>
                    </form>
                  @endif
                </div>
                <div style="font-weight:700;margin-top:.35rem">{{ $slot->displayTitle() }}</div>
                <div class="mute" style="font-size:.78rem;margin-top:.15rem">
                  @if ($viewMode === 'teacher')
                    {{ $slot->section?->label() ?? '-' }}
                  @else
                    {{ $slot->teacher?->user?->name ?? 'No teacher' }}
                  @endif
                  @if ($slot->room_no) · Rm {{ $slot->room_no }} @endif
                </div>
              </div>
            @endforeach
          </div>
        @endif
      </div>
    @endforeach
  </div>
@endif

{{-- ===================== TAB 2: EXAM ROUTINE ===================== --}}
@if ($tab === 'exam')
  @if ($exams->isEmpty())
    <div class="card" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
      <div>
        <strong>No exams found for {{ $year?->name ?? 'current year' }}.</strong>
        <div class="mute">Create an exam first in Exam &amp; Results, or create an Academic Year in Settings if missing.</div>
      </div>
      <div style="display:flex;gap:.45rem;flex-wrap:wrap">
        @if (! $year)
          @can('management.settings')
            <a class="btn sec sm" href="{{ route('settings.edit') }}#academic-years">+ Create Academic Year</a>
          @endcan
        @endif
        @can('results.marks')
          <a class="btn sm" href="{{ route('results.index') }}">+ Create Exam in Exam &amp; Results &rarr;</a>
        @endcan
      </div>
    </div>
  @else
    <form method="get" action="{{ route('routines.index') }}" class="card row">
      <input type="hidden" name="tab" value="exam">
      <div style="flex:1.5">
        <label>Exam</label>
        <select name="exam_id" style="width:100%">
          @foreach ($exams as $ex)
            <option value="{{ $ex->id }}" @selected($selectedExam && $selectedExam->id === $ex->id)>{{ $ex->name }}</option>
          @endforeach
        </select>
      </div>
      <div style="flex:1">
        <label>Class</label>
        <select name="school_class_id" style="width:100%">
          @foreach ($classes as $c)
            <option value="{{ $c->id }}" @selected($selectedClass && $selectedClass->id === $c->id)>{{ $c->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="fit"><button>Show Schedule</button></div>
      @if ($selectedExam && $selectedClass)
        <div class="fit">
          <a class="btn sec" target="_blank" href="{{ route('routines.exam.print', ['exam_id' => $selectedExam->id, 'school_class_id' => $selectedClass->id]) }}">Print Exam Routine</a>
        </div>
      @endif
    </form>

    @if ($canManage && $selectedExam && $selectedClass)
    <div class="card">
      <h2>Add Exam Paper — {{ $selectedExam->name }} ({{ $selectedClass->name }})</h2>
      <form method="post" action="{{ route('routines.exam.store') }}">
        @csrf
        <input type="hidden" name="exam_id" value="{{ $selectedExam->id }}">
        <input type="hidden" name="school_class_id" value="{{ $selectedClass->id }}">
        <div class="grid grid-3">
          <div>
            <label>Subject</label>
            <select name="subject_id" style="width:100%">
              <option value="">-- Select Subject --</option>
              @foreach ($subjects as $sub)
                <option value="{{ $sub->id }}" @selected(old('subject_id') == $sub->id)>{{ $sub->name }} ({{ $sub->code }})</option>
              @endforeach
            </select>
          </div>
          <div>
            <label>Or Custom Paper Title</label>
            <input name="custom_subject" value="{{ old('custom_subject') }}" placeholder="e.g. Physics Practical" style="width:100%">
          </div>
          <div>
            <label>Exam Date *</label>
            <input type="date" name="exam_date" value="{{ old('exam_date', today()->toDateString()) }}" required style="width:100%">
          </div>
          <div>
            <label>Start Time *</label>
            <input type="time" name="start_time" value="{{ old('start_time', '10:00') }}" required style="width:100%">
          </div>
          <div>
            <label>End Time *</label>
            <input type="time" name="end_time" value="{{ old('end_time', '13:00') }}" required style="width:100%">
          </div>
          <div>
            <label>Hall / Room No</label>
            <input name="room_no" value="{{ old('room_no') }}" placeholder="e.g. Hall A / Room 102" style="width:100%">
          </div>
        </div>
        <div style="margin-top:.65rem">
          <label>Instructions (Optional)</label>
          <input name="instructions" value="{{ old('instructions') }}" placeholder="e.g. Bring geometry box and admit card" style="width:100%">
        </div>
        <div style="margin-top:.85rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem">
          <span class="mute" style="font-size:.8rem">Also appears automatically on student Admit Cards for this class &amp; exam.</span>
          <button type="submit">Save Exam Paper</button>
        </div>
      </form>
    </div>
    @endif

    <div class="card">
      <h2>{{ $selectedExam?->name }} — {{ $selectedClass?->name }} Exam Schedule</h2>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Date</th>
              <th>Day</th>
              <th>Time</th>
              <th>Subject / Paper</th>
              <th>Room</th>
              <th>Instructions</th>
              @if ($canManage)<th></th>@endif
            </tr>
          </thead>
          <tbody>
          @forelse ($examSlots as $es)
            <tr>
              <td class="num"><strong>{{ $es->exam_date->format('Y-m-d') }}</strong></td>
              <td>{{ $es->exam_date->format('l') }}</td>
              <td class="num">{{ \App\Support\SchoolTime::fmt($es->start_time) }} – {{ \App\Support\SchoolTime::fmt($es->end_time) }}</td>
              <td><strong>{{ $es->displaySubject() }}</strong></td>
              <td>{{ $es->room_no ?: '-' }}</td>
              <td class="mute">{{ $es->instructions ?: '-' }}</td>
              @if ($canManage)
                <td style="text-align:right">
                  <form method="post" action="{{ route('routines.exam.destroy', $es->id) }}" class="inline">
                    @csrf @method('DELETE')
                    <button type="submit" class="bad-soft sm">Remove</button>
                  </form>
                </td>
              @endif
            </tr>
          @empty
            <tr><td colspan="{{ $canManage ? 7 : 6 }}" class="mute">No exam dates added for this class yet.</td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
    </div>
  @endif
@endif

{{-- ===================== TAB 3: HOLIDAYS & GOVT. CALENDAR ===================== --}}
@if ($tab === 'holidays')
  <div class="grid grid-2" style="margin-bottom:1rem">
    <div class="card">
      <span class="eyebrow">Weekly Routine</span>
      <h2>Weekly Off-Days</h2>
      <p class="mute" style="margin-bottom:.65rem">Automatically treated as holidays in Attendance Kiosk, Daily Reports, and Telegram summaries.</p>
      @if ($canManage)
        <form method="post" action="{{ route('attendance.holidays.weekly') }}">
          @csrf
          <div style="display:flex;flex-wrap:wrap;gap:.65rem;margin-bottom:.85rem">
            @foreach ($weekdays as $dKey => $dLabel)
              <label class="check-label">
                <input type="checkbox" name="days[]" value="{{ $dKey }}" @checked(in_array($dKey, $weeklyDays, true))>
                <span>{{ $dLabel }}</span>
              </label>
            @endforeach
          </div>
          <button type="submit" class="sec sm">Save Weekly Off-Days</button>
        </form>
      @else
        <div>
          @foreach ($weeklyDays as $dKey)
            <span class="tag warn">{{ $weekdays[$dKey] ?? $dKey }}</span>
          @endforeach
        </div>
      @endif
    </div>

    <div class="card">
      <span class="eyebrow">Bangladesh Govt. Calendar</span>
      <h2>Mandatory Government Holidays ({{ $calYear }})</h2>
      <p class="mute" style="margin-bottom:.65rem">One-click import of fixed national &amp; mandatory Government calendar holidays (21 Feb, 26 Mar, 14 Apr, 1 May, 5 Aug, 16 Dec, 25 Dec).</p>
      <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
        <form method="get" action="{{ route('routines.index') }}" class="inline" style="display:flex;gap:.4rem;align-items:center">
          <input type="hidden" name="tab" value="holidays">
          <input type="number" name="cal_year" min="2000" max="2100" value="{{ $calYear }}" style="width:96px">
          <button type="submit" class="sec sm">Switch Year</button>
        </form>
        @if ($canManage)
          <form method="post" action="{{ route('routines.holidays.govt') }}" class="inline">
            @csrf
            <input type="hidden" name="cal_year" value="{{ $calYear }}">
            <button type="submit" class="sm">+ Load {{ $calYear }} Govt. Holidays</button>
          </form>
        @endif
        <a class="btn sec sm" target="_blank" href="{{ route('routines.holidays.print', ['cal_year' => $calYear]) }}">Print Calendar</a>
      </div>
    </div>
  </div>

  @if ($canManage)
  <div class="card">
    <h2>Add Holiday or Vacation Range</h2>
    <p class="mute" style="margin-bottom:.65rem">Add single-day holidays or multi-day vacations (e.g. Ramadan &amp; Eid-ul-Fitr, Eid-ul-Adha, Durga Puja, Summer/Winter Vacation).</p>
    <form method="post" action="{{ route('routines.holidays.store') }}" class="row">
      @csrf
      <div>
        <label>Start Date *</label>
        <input type="date" name="start_date" value="{{ old('start_date', $calYear . '-01-01') }}" required style="width:100%">
      </div>
      <div>
        <label>End Date (Optional)</label>
        <input type="date" name="end_date" value="{{ old('end_date') }}" style="width:100%">
      </div>
      <div style="flex:2">
        <label>Holiday / Vacation Title *</label>
        <input name="title" value="{{ old('title') }}" required placeholder="e.g. Eid-ul-Fitr Vacation" style="width:100%">
      </div>
      <div>
        <label>Category *</label>
        <select name="type" style="width:100%">
          @foreach ($holidayTypes as $hKey => $hLabel)
            <option value="{{ $hKey }}" @selected(old('type', 'government') === $hKey)>{{ $hLabel }}</option>
          @endforeach
        </select>
      </div>
      <div class="fit"><button type="submit">Save Holiday</button></div>
    </form>
  </div>
  @endif

  <div class="card">
    <div class="card-header">
      <h2>Holiday Calendar — <span class="num">{{ $calYear }}</span></h2>
      <span class="mute">{{ $holidays->count() }} scheduled day(s)</span>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Date</th>
            <th>Day</th>
            <th>Title</th>
            <th>Category</th>
            @if ($canManage)<th></th>@endif
          </tr>
        </thead>
        <tbody>
        @forelse ($holidays as $h)
          <tr>
            <td class="num"><strong>{{ $h->holiday_date->format('Y-m-d') }}</strong></td>
            <td>{{ $h->holiday_date->format('l') }}</td>
            <td><strong>{{ $h->title }}</strong></td>
            <td>
              <span class="tag {{ $h->type === 'government' ? 'ok' : 'warn' }}">
                {{ $holidayTypes[$h->type] ?? ucfirst($h->type) }}
              </span>
            </td>
            @if ($canManage)
              <td style="text-align:right">
                <form method="post" action="{{ route('routines.holidays.destroy', $h->id) }}" class="inline">
                  @csrf @method('DELETE')
                  <button type="submit" class="bad-soft sm">Remove</button>
                </form>
              </td>
            @endif
          </tr>
        @empty
          <tr><td colspan="{{ $canManage ? 5 : 4 }}" class="mute">No holidays added for {{ $calYear }} yet. Click "+ Load {{ $calYear }} Govt. Holidays" above to start.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </div>
@endif
@endsection
