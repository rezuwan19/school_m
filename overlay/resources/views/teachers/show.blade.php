@extends('layout')
@section('title', $teacher->user->name ?? 'Teacher')
@section('content')
<a class="back-link" href="{{ route('teachers.index') }}">&larr; Teachers</a>

@php($isHead = $teacher->user?->hasRole('head_teacher'))

<div class="card">
  <div style="display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:.75rem">
    <div>
      <div class="uid">{{ $teacher->uid }}</div>
      <h1 style="margin:.45rem 0 .25rem">{{ $teacher->user->name ?? '-' }}</h1>
      <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.4rem">
        <span class="tag {{ $teacher->status === 'active' ? 'ok' : 'bad' }}">{{ $teacher->status }}</span>
        @if ($isHead)<span class="tag ok">Head Teacher (Headmaster)</span>@endif
        <span class="tag">{{ $teacher->designation ?? 'Teacher' }}</span>
      </div>
    </div>
    <a class="btn sec sm" href="{{ route('teachers.idcard', $teacher->uid) }}" target="_blank">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="12" r="2"/><path d="M14 10h4M14 14h4"/></svg>
      ID card (with barcode)
    </a>
  </div>
  <p class="mute num" style="margin-top:.8rem">Employee no.: {{ $teacher->employee_no }} &middot; Email: {{ $teacher->user->email ?? '-' }} &middot; Phone: {{ $teacher->phone ?? '-' }} &middot; Joined: {{ $teacher->joined_on?->toDateString() ?? '-' }}</p>

  @if ($canAppointHead && $teacher->user)
    <div class="divider"></div>
    <form method="post" action="{{ route('teachers.role', $teacher->uid) }}" class="row">@csrf
      <div>
        <label>Position in school hierarchy</label>
        <select name="role" style="width:100%">
          <option value="teacher" @selected(! $isHead)>Teacher (Class / Subject)</option>
          <option value="head_teacher" @selected($isHead)>Head Teacher (Headmaster)</option>
        </select>
      </div>
      <div class="fit"><button class="sec">Update position</button></div>
    </form>
  @endif

  @if (auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']) && ! $isHead)
    <div class="divider"></div>
    <form method="post" action="{{ route('teachers.attendance_scope', $teacher->uid) }}" class="row" style="align-items:center">@csrf
      <div>
        <label class="check-label">
          <input type="checkbox" name="can_take_all_attendance" value="1" @checked($teacher->can_take_all_attendance)>
          <span>Allow taking student attendance across all classes (Principal / Headmaster delegation)</span>
        </label>
      </div>
      <div class="fit"><button class="sec sm">Save attendance permission</button></div>
    </form>
  @endif
</div>

<div class="card">
  <h2>Class head (Class Teacher)</h2>
  <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:.75rem">
    @forelse ($headed as $s)<span class="tag">{{ $s->label() }}</span>@empty<span class="mute">Not the head of any class</span>@endforelse
  </div>
  <form method="post" action="{{ route('teachers.head', $teacher->uid) }}" class="row">@csrf
    <div><label>Make class head of this section</label><select name="section_id" style="width:100%">@foreach ($sections as $s)<option value="{{ $s->id }}">{{ $s->label() }}</option>@endforeach</select></div>
    <div class="fit"><button class="sec">Assign</button></div>
  </form>
</div>

<div class="card">
  <div class="card-header">
    <div>
      <h2>Subject teacher assignments ({{ $year?->name }})</h2>
      <p class="mute" style="margin-top:.15rem">Assign multiple classes and subjects—for example Class 6, 7, 8 Bangla and Class 9, 10 English (1st &amp; 2nd Paper).</p>
    </div>
    <span class="tag num">{{ $assignments->count() }} total</span>
  </div>

  <div class="table-wrap" style="margin-bottom:1.1rem">
    <table>
      <thead><tr><th>Year</th><th>Class / Section</th><th>Subject</th><th>Paper / Code</th><th></th></tr></thead>
      <tbody>
      @forelse ($assignments as $a)
        <tr>
          <td class="num">{{ $a->year }}</td>
          <td><strong>{{ $a->class }} - {{ $a->section }}</strong></td>
          <td>
            <strong>{{ $a->subject }}</strong>
            @if (str_ends_with($a->subject, '- I') || str_contains($a->subject, '1st'))
              <span class="tag">1st Paper</span>
            @elseif (str_ends_with($a->subject, '- II') || str_contains($a->subject, '2nd'))
              <span class="tag">2nd Paper</span>
            @endif
          </td>
          <td class="num mute">{{ $a->subject_code ?? '-' }}{{ $a->pair_key ? ' · ' . $a->pair_key : '' }}</td>
          <td style="text-align:right">
            <form method="post" action="{{ route('teachers.assign.remove', [$teacher->uid, $a->id]) }}" class="inline">@csrf @method('DELETE')
              <button class="bad-soft sm">Remove</button>
            </form>
          </td>
        </tr>
      @empty
        <tr><td colspan="5" class="mute">No subject assignments yet.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>

  {{-- Multi-group Class × Subject Assignment Builder --}}
  <form method="post" action="{{ route('teachers.assign', $teacher->uid) }}" id="multiAssignForm">@csrf
    <div id="assignmentGroupsWrap">
      <div class="inset-panel assign-group-block" data-group-index="0" style="margin-bottom:.75rem">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.55rem">
          <span class="eyebrow">Assignment Group #1 — Pick Class(es) &amp; Subject(s)</span>
        </div>

        <div style="margin-bottom:.7rem">
          <div style="font-size:.82rem;font-weight:600;margin-bottom:.35rem">1. Select one or more Classes / Sections:</div>
          <div style="display:flex;flex-wrap:wrap;gap:.35rem .85rem">
            @foreach ($sections as $s)
              <label class="check-label">
                <input type="checkbox" data-field="section_ids" name="groups[0][section_ids][]" value="{{ $s->id }}">
                <span>{{ $s->label() }}</span>
              </label>
            @endforeach
          </div>
        </div>

        <div>
          <div style="font-size:.82rem;font-weight:600;margin-bottom:.35rem">2. Select Subject(s) taught in those classes (including 1st / 2nd Paper):</div>
          <div style="display:flex;flex-wrap:wrap;gap:.35rem .85rem">
            @foreach ($subjects as $sub)
              <label class="check-label">
                <input type="checkbox" data-field="subject_ids" name="groups[0][subject_ids][]" value="{{ $sub->id }}">
                <span>
                  {{ $sub->name }}
                  @if ($sub->code)<small class="mute num">({{ $sub->code }})</small>@endif
                </span>
              </label>
            @endforeach
          </div>
        </div>
      </div>
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:.55rem;align-items:center">
      <button type="button" class="sec sm" id="addAssignGroupBtn">+ Add another class-subject group (e.g. Class 9-10 English)</button>
      <button type="submit">Save subject assignments</button>
    </div>
  </form>

  <details class="apple-disclosure">
    <summary>+ Create a new subject (Single or 1st &amp; 2nd Paper)</summary>
    <form method="post" action="{{ route('teachers.subjects.store') }}" class="row">@csrf
      <div style="flex:2">
        <label>Subject name *</label>
        <input name="name" placeholder="e.g. General Science or Bangla" required style="width:100%">
      </div>
      <div>
        <label>Paper option</label>
        <select name="paper_mode" style="width:100%">
          <option value="single">Single subject</option>
          <option value="both">Both 1st Paper (- I) &amp; 2nd Paper (- II)</option>
        </select>
      </div>
      <div>
        <label>Code (optional)</label>
        <input name="code" placeholder="e.g. 127" style="width:100%">
      </div>
      <div>
        <label>CQ / MCQ / Prac</label>
        <div style="display:flex;gap:.3rem">
          <input type="number" name="board_cq" value="70" min="0" style="width:4.2rem" title="CQ">
          <input type="number" name="board_mcq" value="30" min="0" style="width:4.2rem" title="MCQ">
          <input type="number" name="board_practical" value="0" min="0" style="width:4.2rem" title="Practical">
        </div>
      </div>
      <div class="fit"><button class="sec">Add subject</button></div>
    </form>
  </details>
</div>

<div class="card">
  <h2>History</h2>
  <div class="table-wrap">
    <table>
      <tbody>
      @foreach ($events as $ev)<tr><td class="num" style="width:7.5rem">{{ $ev->occurred_on->toDateString() }}</td><td><strong>{{ $ev->event }}</strong></td></tr>@endforeach
      </tbody>
    </table>
  </div>
  <div class="divider"></div>
  @if ($teacher->status === 'active')
  <form method="post" action="{{ route('teachers.left', $teacher->uid) }}" class="row">@csrf
    <div><label>Date left</label><input type="date" name="left_on" value="{{ today()->toDateString() }}" style="width:100%"></div>
    <div style="flex:3"><label>Reason</label><input name="reason" style="width:100%"></div>
    <div class="fit"><button class="bad">Mark as "Left" (login disabled)</button></div>
  </form>
  @else
  <form method="post" action="{{ route('teachers.readmit', $teacher->uid) }}">@csrf<button class="sec">Re-activate</button></form>
  @endif
</div>

@push('scripts')
<script>
(function () {
  const wrap = document.getElementById('assignmentGroupsWrap');
  const addBtn = document.getElementById('addAssignGroupBtn');
  if (!wrap || !addBtn) return;

  let nextIdx = 1;
  addBtn.addEventListener('click', () => {
    const first = wrap.querySelector('.assign-group-block');
    const clone = first.cloneNode(true);
    const idx = nextIdx++;
    clone.dataset.groupIndex = String(idx);
    const header = clone.querySelector('.eyebrow');
    header.textContent = 'Assignment Group #' + (idx + 1) + ' — Pick Class(es) & Subject(s)';

    const removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'ghost sm';
    removeBtn.textContent = 'Remove group';
    removeBtn.addEventListener('click', () => clone.remove());
    header.parentElement.appendChild(removeBtn);

    clone.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
      cb.checked = false;
      const field = cb.dataset.field;
      cb.name = 'groups[' + idx + '][' + field + '][]';
    });

    wrap.appendChild(clone);
  });
})();
</script>
@endpush
@endsection
