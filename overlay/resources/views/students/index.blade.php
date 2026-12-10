@extends('layout')
@section('title', 'Students')
@section('content')
<div class="page-head">
  <div>
    <h1>Students</h1>
    <p class="page-head-sub">Search &amp; filter students by name, permanent ID, admission number, birth certificate, class, religion, blood group, or status.</p>
  </div>
  <div class="page-actions">
    @if (! empty($canConfigureFields))
      <a class="btn sec" href="{{ route('students.field_config') }}">Year field settings</a>
    @endif
    <a class="btn sec" href="{{ route('students.index', array_merge(request()->query(), ['export' => 'csv'])) }}">Export Excel (CSV)</a>
    <a class="btn sec" href="{{ route('students.index', array_merge(request()->query(), ['export' => 'print'])) }}" target="_blank">Print / Save PDF</a>
    <a class="btn sec" href="{{ route('idcards.students.bulk', array_filter(['year_id' => $filters['year_id'] ?? null, 'class_id' => $filters['class_id'] ?? null, 'section_id' => $filters['section_id'] ?? null, 'page_size' => 'A4', 'per_page' => 8])) }}" target="_blank">Bulk ID Cards (A4 PDF)</a>
    @can('students.create')
      <a class="btn" href="{{ route('students.create') }}">+ New admission</a>
    @endcan
  </div>
</div>

<form method="get" action="{{ route('students.index') }}" class="card">
  <div class="row">
    <div style="flex:2.4">
      <label for="student-search">Search (Name / ID / Admission No. / Birth Cert. / Phone)</label>
      <input id="student-search" name="q" value="{{ $filters['q'] ?? $q }}" placeholder="e.g. Rahim, S0000123, ADM-2026-01, or Birth Cert No." style="width:100%" oninput="const q=this.value.toLowerCase();document.querySelectorAll('.students-list-table tbody tr').forEach(tr=>{tr.style.display=tr.textContent.toLowerCase().includes(q)?'':'none';});">
    </div>
    <div>
      <label for="flt-year">Academic Year</label>
      <select id="flt-year" name="year_id" style="width:100%">
        <option value="">All years</option>
        @foreach ($years as $y)
          <option value="{{ $y->id }}" @selected(($filters['year_id'] ?? null) === (int) $y->id)>{{ $y->name }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="flt-class">Class</label>
      <select id="flt-class" name="class_id" style="width:100%">
        <option value="">All classes</option>
        @foreach ($classes as $c)
          <option value="{{ $c->id }}" @selected(($filters['class_id'] ?? null) === (int) $c->id)>{{ $c->name }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="flt-section">Section</label>
      <select id="flt-section" name="section_id" style="width:100%">
        <option value="">All sections</option>
        @foreach ($sections as $sec)
          <option value="{{ $sec->id }}" @selected(($filters['section_id'] ?? null) === (int) $sec->id)>{{ $sec->label() }}</option>
        @endforeach
      </select>
    </div>
  </div>

  <div class="row" style="margin-top:.55rem">
    <div>
      <label for="flt-religion">Religion</label>
      <select id="flt-religion" name="religion" style="width:100%">
        <option value="">All religions</option>
        <option value="Islam" @selected(($filters['religion'] ?? '') === 'Islam')>Islam</option>
        <option value="Hindu" @selected(($filters['religion'] ?? '') === 'Hindu')>Hindu</option>
      </select>
    </div>
    <div>
      <label for="flt-blood">Blood Group</label>
      <select id="flt-blood" name="blood_group" style="width:100%">
        <option value="">All blood groups</option>
        @foreach (\App\Models\Student::BLOOD_GROUPS as $bg)
          <option value="{{ $bg }}" @selected(($filters['blood_group'] ?? '') === $bg)>{{ $bg }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="flt-status">Student Status</label>
      <select id="flt-status" name="status" style="width:100%">
        <option value="">All statuses</option>
        @foreach (\App\Models\Student::STATUSES as $stKey => $stLabel)
          <option value="{{ $stKey }}" @selected(($filters['status'] ?? '') === $stKey)>{{ $stLabel }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="flt-reg-status">Verification Status</label>
      <select id="flt-reg-status" name="registration_status" style="width:100%">
        <option value="">All verification states</option>
        @foreach (\App\Models\Student::REGISTRATION_STATUSES as $rsKey => $rsLabel)
          <option value="{{ $rsKey }}" @selected(($filters['registration_status'] ?? '') === $rsKey)>{{ $rsLabel }}</option>
        @endforeach
      </select>
    </div>
    <div class="fit" style="display:flex;gap:.45rem">
      <button type="submit">Apply filters</button>
      @if (array_filter($filters ?? []))
        <a class="btn sec" href="{{ route('students.index') }}">Reset</a>
      @endif
    </div>
  </div>
</form>

<div class="card">
  <div class="table-wrap">
    <table class="students-list-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Student</th>
          <th>Class / Roll</th>
          <th>Religion &amp; Blood</th>
          <th>Guardian Phone</th>
          <th>Status</th>
          <th>Verification</th>
        </tr>
      </thead>
      <tbody>
      @forelse ($students as $s)
        @php($e = $s->currentEnrollment())
        @php($photoDoc = $s->photoDocument())
        <tr>
          <td>
            <a class="uid" href="{{ route('students.show', $s->uid) }}">{{ $s->uid }}</a>
            @if ($s->admission_no)<div class="mute num" style="font-size:.75rem">{{ $s->admission_no }}</div>@endif
          </td>
          <td>
            <div style="display:flex;align-items:center;gap:.55rem">
              @if ($photoDoc)
                <img src="{{ route('students.documents.show', [$s->uid, $photoDoc->id]) }}" alt="" style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:1px solid var(--border)">
              @else
                <span class="user-avatar" style="width:32px;height:32px;font-size:.78rem">{{ mb_strtoupper(mb_substr($s->name, 0, 1)) }}</span>
              @endif
              <div>
                <a href="{{ route('students.show', $s->uid) }}" style="color:var(--text);text-decoration:none"><strong>{{ $s->name }}</strong></a>
                @if ($s->name_bn)<div class="mute" style="font-size:.78rem">{{ $s->name_bn }}</div>@endif
              </div>
            </div>
          </td>
          <td class="num">
            @if ($e)
              {{ $e->label() }} ({{ $e->academicYear->name }})
              @if ($e->shift)<span class="mute">&middot; {{ $e->shift }}</span>@endif
            @else
              <span class="mute">Unenrolled / Draft</span>
            @endif
          </td>
          <td>
            @if ($s->religion)<span class="tag">{{ $s->religion }}</span>@endif
            @if ($s->blood_group)<span class="tag num">{{ $s->blood_group }}</span>@endif
            @if (! $s->religion && ! $s->blood_group)<span class="mute">-</span>@endif
          </td>
          <td class="num">{{ $s->guardian_phone ?? $s->father_mobile ?? '-' }}</td>
          <td>
            <span class="tag {{ $s->status === 'active' ? 'ok' : ($s->status === 'graduated' ? 'warn' : 'bad') }}">{{ $s->statusLabel() }}</span>
          </td>
          <td>
            @php($rs = $s->registration_status ?? 'approved')
            <span class="tag {{ $rs === 'approved' ? 'ok' : (in_array($rs, ['rejected', 'correction_required'], true) ? 'bad' : 'warn') }}">
              {{ $s->registrationStatusLabel() }}
            </span>
          </td>
        </tr>
      @empty
        <tr><td colspan="7" class="mute">No students found matching your search or filter criteria.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <div style="margin-top:.85rem">{{ $students->links() }}</div>
</div>
@endsection
