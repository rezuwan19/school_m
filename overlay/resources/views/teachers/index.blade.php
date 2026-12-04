@extends('layout')
@section('title', 'Teachers')
@section('content')
<div class="page-head">
  <div>
    <h1>Teachers</h1>
    <p class="page-head-sub">Organized across Head Teacher (Headmaster), Class Teachers, and Subject Teachers.</p>
  </div>
  <a class="btn" href="{{ route('teachers.create') }}">+ New teacher</a>
</div>

<div class="grid">
  <div class="card stat-card">
    <div class="stat-label">Active teachers</div>
    <div class="stat">{{ $counts['active'] }}</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Head Teacher (Headmaster)</div>
    <div class="stat">{{ $counts['head'] }}</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Class Teachers</div>
    <div class="stat">{{ $counts['class'] }}</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Subject Teachers ({{ $year?->name ?? 'Current' }})</div>
    <div class="stat">{{ $counts['subject'] }}</div>
  </div>
</div>

<div class="segmented-wrap">
  <nav class="segmented" data-segmented aria-label="Teacher hierarchy filter">
    <a class="{{ $group === 'all' ? 'is-active' : '' }}" href="{{ route('teachers.index') }}">All</a>
    <a class="{{ $group === 'head_teacher' ? 'is-active' : '' }}" href="{{ route('teachers.index', ['group' => 'head_teacher']) }}">Head Teacher</a>
    <a class="{{ $group === 'class_teacher' ? 'is-active' : '' }}" href="{{ route('teachers.index', ['group' => 'class_teacher']) }}">Class Teachers</a>
    <a class="{{ $group === 'subject_teacher' ? 'is-active' : '' }}" href="{{ route('teachers.index', ['group' => 'subject_teacher']) }}">Subject Teachers</a>
  </nav>
</div>

<div class="card">
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Name</th><th>Hierarchy &amp; Assignments</th><th>Employee no.</th><th>Status</th></tr></thead>
      <tbody>
      @forelse ($teachers as $t)
        @php($isHead = $t->user?->hasRole('head_teacher'))
        @php($subs = $subjectMap->get($t->id, collect()))
        @php($photoDoc = $t->photoDocument())
        <tr>
          <td><a class="uid" href="{{ route('teachers.show', $t->uid) }}">{{ $t->uid }}</a></td>
          <td>
            <div style="display:flex;align-items:center;gap:.55rem">
              @if ($photoDoc)
                <img src="{{ route('teachers.documents.show', [$t->uid, $photoDoc->id]) }}" alt="" style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:1px solid var(--border)">
              @else
                <span class="user-avatar" style="width:32px;height:32px;font-size:.78rem">{{ mb_strtoupper(mb_substr($t->user->name ?? 'T', 0, 1)) }}</span>
              @endif
              <div>
                <strong>{{ $t->user->name ?? '-' }}</strong>
                @if ($t->designation)<div class="mute">{{ $t->designation }}</div>@endif
              </div>
            </div>
          </td>
          <td>
            <div style="display:flex;flex-wrap:wrap;gap:.35rem">
              @if ($isHead)<span class="tag ok">Head Teacher</span>@endif
              @if ($t->can_take_all_attendance)<span class="tag ok">All-class attendance</span>@endif
              @foreach ($t->sectionsHeaded as $sec)
                <span class="tag">Class Teacher: {{ $sec->label() }}</span>
              @endforeach
              @if ($subs->isNotEmpty())
                @foreach ($subs->groupBy(fn ($x) => $x->class . '-' . $x->section) as $clsSec => $items)
                  <span class="tag">{{ $clsSec }}: {{ $items->pluck('subject')->implode(', ') }}</span>
                @endforeach
              @elseif (! $isHead && $t->sectionsHeaded->isEmpty())
                <span class="mute">Unassigned</span>
              @endif
            </div>
          </td>
          <td class="num">{{ $t->employee_no }}</td>
          <td><span class="tag {{ $t->status === 'active' ? 'ok' : 'bad' }}">{{ $t->status }}</span></td>
        </tr>
      @empty
        <tr><td colspan="5" class="mute">No teachers yet.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <div style="margin-top:.85rem">{{ $teachers->links() }}</div>
</div>
@endsection
