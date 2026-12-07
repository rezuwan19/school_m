@extends('layout')
@section('title', 'Exam & Results')
@section('content')
<div class="page-head">
  <div>
    <h1>Exam &amp; Results</h1>
    <p class="page-head-sub">
      @if ($isManager)
        Create class-specific exams with automatic exam fees, and enter or import subject marks.
      @else
        Scoped to the class &amp; subject(s) assigned to you. Other classes and subjects are locked.
      @endif
    </p>
  </div>
  <div class="page-actions" style="display:flex;gap:.45rem;flex-wrap:wrap">
    @can('management.settings')
      <a class="btn sec sm" href="{{ route('settings.edit') }}#academic-years">Academic Years</a>
    @endcan
    @if (Route::has('routines.index'))
      <a class="btn sec sm" href="{{ route('routines.index', ['tab' => 'exam']) }}">Exam Routine</a>
    @endif
    @if (Route::has('admit_cards.index'))
      <a class="btn sec sm" href="{{ route('admit_cards.index') }}">Admit Cards</a>
    @endif
  </div>
</div>

@if (! $year)
  <div class="card" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
    <div>
      <strong>Create an academic year first.</strong>
      <div class="mute">An active Academic Year (e.g. {{ date('Y') }}) is required before creating exams or entering marks.</div>
    </div>
    @can('management.settings')
      <a class="btn" href="{{ route('settings.edit') }}#academic-years">+ Create Academic Year &rarr;</a>
    @endcan
  </div>
@else
  @if ($isManager)
  <form method="post" action="{{ route('results.exams.store') }}" class="card">@csrf
    <h2>Create exam (with optional class-specific Exam Fee)</h2>
    <p class="mute" style="margin-bottom:.75rem">Select the class(es) taking this exam. If you enter an Exam Fee, ONLY active students in the selected class(es) receive the Exam Fee invoice—other classes will not see it.</p>
    <div class="row">
      <div style="flex:2">
        <label for="new-exam">Exam name *</label>
        <input id="new-exam" name="name" placeholder="e.g. Half Yearly {{ $year->name }}" required style="width:100%">
      </div>
      <div>
        <label for="exam-fee">Exam fee (৳, optional)</label>
        <input id="exam-fee" type="number" step="0.01" min="0" name="exam_fee" placeholder="e.g. 300" class="num" style="width:100%">
      </div>
      <div>
        <label for="exam-due">Fee due date</label>
        <input id="exam-due" type="date" name="fee_due_date" value="{{ today()->addDays(10)->toDateString() }}" style="width:100%">
      </div>
    </div>

    <div class="inset-panel" style="margin-top:.85rem">
      <div class="eyebrow" style="margin-bottom:.45rem">Target classes (leave all unchecked for All Classes)</div>
      <div style="display:flex;flex-wrap:wrap;gap:.45rem .95rem">
        @foreach ($classes as $c)
          <label class="check-label">
            <input type="checkbox" name="class_ids[]" value="{{ $c->id }}">
            <span>{{ $c->name }}</span>
          </label>
        @endforeach
      </div>
    </div>

    <div style="margin-top:.95rem"><button>Create exam</button></div>
  </form>
  @endif

  @if ($exams->isEmpty())
    <div class="card mute">No exam has been created for {{ $year->name }} yet.</div>
  @elseif ($assignments->isEmpty())
    <div class="card mute">No assigned class &amp; subject matches this exam in {{ $year->name }}.</div>
  @else
    <form method="get" action="{{ route('results.index') }}" class="card row">
      <div>
        <label>Exam</label>
        <select name="exam_id" onchange="this.form.submit()" style="width:100%">
          @foreach ($exams as $ex)
            <option value="{{ $ex->id }}" @selected($exam && $exam->id === $ex->id)>
              {{ $ex->name }}{{ $ex->exam_fee ? ' (Fee ৳' . number_format($ex->exam_fee, 0) . ')' : '' }}
            </option>
          @endforeach
        </select>
      </div>
      <div style="flex:2">
        <label>Assigned class &amp; subject</label>
        <select name="assignment" style="width:100%">
          @foreach ($assignments as $a)
            @php($val = $a->section_id . ':' . $a->subject_id)
            <option value="{{ $val }}" @selected($selectedAssignment && ($selectedAssignment->section_id . ':' . $selectedAssignment->subject_id) === $val)>
              {{ $a->section_label }} &mdash; {{ $a->subject_name }}
            </option>
          @endforeach
        </select>
      </div>
      <div class="fit"><button>Load sheet</button></div>
    </form>

    @if ($exam && $section && $subject)
      {{-- CSV Import --}}
      <div class="card">
        <div class="card-header">
          <h2>Import CSV &mdash; {{ $section->label() }} &middot; {{ $subject->name }}</h2>
          <a class="btn sec sm" href="{{ route('results.template', ['exam_id' => $exam->id, 'section_id' => $section->id, 'subject_id' => $subject->id]) }}">Download CSV template</a>
        </div>
        <p class="mute" style="margin-bottom:.75rem">CSV columns: <code>uid,cq,mcq,practical,absent</code> (e.g. <code>S0000018,62,24,0,0</code>). Only students enrolled in <strong>{{ $section->label() }}</strong> are accepted.</p>
        <form method="post" action="{{ route('results.import') }}" enctype="multipart/form-data" class="row">@csrf
          <input type="hidden" name="exam_id" value="{{ $exam->id }}">
          <input type="hidden" name="section_id" value="{{ $section->id }}">
          <input type="hidden" name="subject_id" value="{{ $subject->id }}">
          <div style="flex:3"><input type="file" name="csv" accept=".csv,text/csv" required style="width:100%"></div>
          <div class="fit"><button class="sec">Import CSV</button></div>
        </form>
      </div>

      {{-- Manual Marks Entry --}}
      <form method="post" action="{{ route('results.marks.save') }}" class="card">@csrf
        <input type="hidden" name="exam_id" value="{{ $exam->id }}">
        <input type="hidden" name="section_id" value="{{ $section->id }}">
        <input type="hidden" name="subject_id" value="{{ $subject->id }}">
        <div class="card-header">
          <h2>{{ $exam->name }} &middot; {{ $section->label() }} &middot; {{ $subject->name }}</h2>
          <span class="tag num">Max: CQ {{ $limits['cq'] }} / MCQ {{ $limits['mcq'] }} / Pr {{ $limits['pr'] }}</span>
        </div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Roll</th><th>ID</th><th>Student</th>
                @if ($limits['cq'] > 0)<th>CQ ({{ $limits['cq'] }})</th>@endif
                @if ($limits['mcq'] > 0)<th>MCQ ({{ $limits['mcq'] }})</th>@endif
                @if ($limits['pr'] > 0)<th>Practical ({{ $limits['pr'] }})</th>@endif
                <th>Absent</th>
              </tr>
            </thead>
            <tbody>
            @forelse ($rows as $row)
              @php($e = $row['enrollment'])
              @php($m = $row['mark'])
              <tr>
                <td class="num">{{ $e->roll_no }}</td>
                <td><span class="uid">{{ $row['student']->uid }}</span></td>
                <td><strong>{{ $row['student']->name }}</strong></td>
                @if ($limits['cq'] > 0)
                  <td><input type="number" step="0.5" min="0" max="{{ $limits['cq'] }}" class="num" style="width:6rem" name="marks[{{ $e->id }}][cq]" value="{{ $m?->cq }}"></td>
                @endif
                @if ($limits['mcq'] > 0)
                  <td><input type="number" step="0.5" min="0" max="{{ $limits['mcq'] }}" class="num" style="width:6rem" name="marks[{{ $e->id }}][mcq]" value="{{ $m?->mcq }}"></td>
                @endif
                @if ($limits['pr'] > 0)
                  <td><input type="number" step="0.5" min="0" max="{{ $limits['pr'] }}" class="num" style="width:6rem" name="marks[{{ $e->id }}][practical]" value="{{ $m?->practical }}"></td>
                @endif
                <td><input type="checkbox" name="marks[{{ $e->id }}][absent]" value="1" @checked((bool) ($m?->is_absent ?? false))></td>
              </tr>
            @empty
              <tr><td colspan="7" class="mute">No active students in this section.</td></tr>
            @endforelse
            </tbody>
          </table>
        </div>
        @if ($rows->isNotEmpty())
          <div style="margin-top:1rem"><button>Save marks</button></div>
        @endif
      </form>
    @endif
  @endif
@endif
@endsection
