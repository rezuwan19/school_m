@extends('layout')
@section('title', 'Staff')
@section('content')
<div class="page-head">
  <div>
    <h1>Staff Directory</h1>
    <p class="page-head-sub">Headmaster, Assistant Teachers (Class &amp; Subject Specialists), Accountants, Peons, and all school staff (Principal, Students &amp; Parents excluded).</p>
  </div>
  <div class="page-actions" style="display:flex;gap:.45rem;flex-wrap:wrap">
    @can('staff.manage')
      <a class="btn sec" href="{{ route('access.index') }}#principal-creator">+ Principal / Director</a>
      <a class="btn sec" href="{{ route('access.index') }}#super-admin-creator">+ Super Admin</a>
    @endcan
    <a class="btn sec" href="{{ route('idcards.teachers.bulk', ['group' => $group, 'page_size' => 'A4', 'per_page' => 8]) }}" target="_blank">Bulk ID Cards (A4 PDF)</a>
    <a class="btn" href="{{ route('teachers.create') }}">+ New staff</a>
  </div>
</div>

@if (! empty($pendingProfileTeacherIds) && auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']))
  <div class="card" style="border:2px solid var(--warn);background:rgba(245,158,11,.06);padding:.85rem 1.15rem;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.75rem">
    <div>
      <span class="tag warn num">{{ count($pendingProfileTeacherIds) }} Pending</span>
      <strong style="margin-left:.45rem">Teacher / Staff profile update request(s) waiting for your approval.</strong>
    </div>
    <a class="btn sm" href="{{ route('fees.approvals') }}#staff-profile-requests">Review &amp; Approve &rarr;</a>
  </div>
@endif

<div class="grid">
  <div class="card stat-card">
    <div class="stat-label">Active Staff</div>
    <div class="stat">{{ $counts['active'] }}</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Headmaster</div>
    <div class="stat">{{ $counts['head'] }}</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Assistant Teachers</div>
    <div class="stat">{{ $counts['assistant'] }}</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">General / Support Staff</div>
    <div class="stat">{{ $counts['general'] }}</div>
  </div>
</div>

@if ($canManageRoles)
  <details class="apple-disclosure" style="margin-bottom:1rem">
    <summary>+ Create a New Staff Role (e.g. Peon, Office Assistant, Librarian, Guard)</summary>
    <form method="post" action="{{ route('teachers.roles.store') }}" class="row" style="margin-top:.65rem">
      @csrf
      <div style="flex:1.2">
        <label>Role Title *</label>
        <input name="display_label" required placeholder="e.g. Peon / Librarian / Lab Assistant" style="width:100%">
      </div>
      <div style="flex:2">
        <label>Short Description (optional)</label>
        <input name="subtitle" placeholder="e.g. Fourth-class support staff" style="width:100%">
      </div>
      <div class="fit"><button type="submit" class="sec">Create Role</button></div>
    </form>
  </details>
@endif

<form method="get" action="{{ route('teachers.index') }}" class="card" style="margin-bottom:1rem">
  <input type="hidden" name="group" value="{{ $group }}">
  <div class="row" style="align-items:end">
    <div style="flex:2.5">
      <label for="staff-search">Search Teachers &amp; Staff (Name / ID / Employee No. / Phone / Designation)</label>
      <input id="staff-search" name="q" value="{{ $q ?? '' }}" placeholder="e.g. Alamgir, T0000018, EMP-01, or 017..." style="width:100%" oninput="const q=this.value.toLowerCase();document.querySelectorAll('#staffDirectoryTable tbody tr').forEach(tr=>{tr.style.display=tr.textContent.toLowerCase().includes(q)?'':'none';});">
    </div>
    <div class="fit" style="display:flex;gap:.4rem">
      <button type="submit">Search</button>
      @if (! empty($q))
        <a class="btn sec" href="{{ route('teachers.index', ['group' => $group]) }}">Reset</a>
      @endif
    </div>
  </div>
</form>

<div class="segmented-wrap">
  <nav class="segmented" data-segmented aria-label="Staff filter">
    <a class="{{ $group === 'all' ? 'is-active' : '' }}" href="{{ route('teachers.index') }}">All Staff</a>
    <a class="{{ $group === 'head_teacher' ? 'is-active' : '' }}" href="{{ route('teachers.index', ['group' => 'head_teacher']) }}">Headmaster</a>
    <a class="{{ $group === 'assistant_teacher' ? 'is-active' : '' }}" href="{{ route('teachers.index', ['group' => 'assistant_teacher']) }}">Assistant Teachers</a>
    <a class="{{ $group === 'class_teacher' ? 'is-active' : '' }}" href="{{ route('teachers.index', ['group' => 'class_teacher']) }}">Class Teachers</a>
    <a class="{{ $group === 'subject_teacher' ? 'is-active' : '' }}" href="{{ route('teachers.index', ['group' => 'subject_teacher']) }}">Subject Assigned</a>
    <a class="{{ $group === 'general_staff' ? 'is-active' : '' }}" href="{{ route('teachers.index', ['group' => 'general_staff']) }}">Other Staff (Peon / Office)</a>
  </nav>
</div>

<div class="card">
  <div class="table-wrap">
    <table id="staffDirectoryTable">
      <thead><tr><th>ID</th><th>Name</th><th>Role, Specialist &amp; Class Assignments</th><th>Employee no.</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      @forelse ($teachers as $t)
        @php($roleName = $t->primaryRoleName())
        @php($roleLabel = $roleSvc->roleLabel($roleName))
        @php($isHead = $roleName === 'head_teacher')
        @php($subs = $subjectMap->get($t->id, collect()))
        @php($photoDoc = $t->photoDocument())
        @php($specLabel = $t->specialistLabel())
        <tr>
          <td><a class="uid" href="{{ route('teachers.show', $t->uid) }}">{{ $t->uid }}</a></td>
          <td>
            <div style="display:flex;align-items:center;gap:.55rem">
              @if ($photoDoc)
                <img src="{{ route('teachers.documents.show', [$t->uid, $photoDoc->id]) }}" alt="" style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:1px solid var(--border)">
              @else
                <span class="user-avatar" style="width:32px;height:32px;font-size:.78rem">{{ mb_strtoupper(mb_substr($t->user->name ?? 'S', 0, 1)) }}</span>
              @endif
              <div>
                <strong>{{ $t->user->name ?? '-' }}</strong>
                @if (in_array($t->id, $pendingProfileTeacherIds ?? [], true))
                  <span class="tag warn">Pending Update</span>
                @endif
                @if ($t->designation)<div class="mute">{{ $t->designation }}</div>@endif
              </div>
            </div>
          </td>
          <td>
            <div style="display:flex;flex-wrap:wrap;gap:.35rem">
              <span class="tag {{ $isHead ? 'ok' : ($t->isTeachingStaff() ? '' : 'warn') }}">{{ $roleLabel }}</span>
              @if ($specLabel)
                <span class="tag ok">Specialist: {{ $specLabel }}</span>
              @endif
              @if ($t->can_take_all_attendance)<span class="tag ok">All-class attendance</span>@endif
              @foreach ($t->sectionsHeaded as $sec)
                <span class="tag">Class Teacher: {{ $sec->label() }}</span>
              @endforeach
              @if ($subs->isNotEmpty())
                @foreach ($subs->groupBy(fn ($x) => $x->class . '-' . $x->section) as $clsSec => $items)
                  <span class="tag">{{ $clsSec }}: {{ $items->pluck('subject')->implode(', ') }}</span>
                @endforeach
              @endif
            </div>
          </td>
          <td class="num">{{ $t->employee_no }}</td>
          <td><span class="tag {{ $t->status === 'active' ? 'ok' : 'bad' }}">{{ $t->status }}</span></td>
          <td style="white-space:nowrap">
            <a class="btn sec sm" href="{{ route('teachers.show', $t->uid) }}#login-access">Reset password</a>
          </td>
        </tr>
      @empty
        <tr><td colspan="6" class="mute">No staff members found in this filter.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <div style="margin-top:.85rem">{{ $teachers->links() }}</div>
</div>
@endsection
