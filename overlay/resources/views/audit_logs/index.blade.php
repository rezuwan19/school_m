@extends('layout')
@section('title', 'System Audit & Change Logs')
@section('content')
<div class="page-head">
  <div>
    <h1>System Audit &amp; Change Logs</h1>
    <p class="page-head-sub">Immutable, tamper-protected history of every action across Super Admins, Principals &amp; Staff</p>
  </div>
  <div class="page-actions">
    <a class="btn sec" href="{{ route('audit_logs.index', array_merge(request()->query(), ['export' => 'csv'])) }}">
      Export CSV
    </a>
    @if (array_filter($filters))
      <a class="btn sec" href="{{ route('audit_logs.index') }}">Reset filters</a>
    @endif
  </div>
</div>

{{-- Summary Metrics --}}
<div class="grid">
  <div class="card stat-card">
    <div class="stat-label">Total Audit Entries</div>
    <div class="stat num">{{ number_format($stats['total']) }}</div>
    <div class="mute">Append-only tamper-protected log</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Changes Today</div>
    <div class="stat num" style="color:var(--ok)">{{ number_format($stats['today']) }}</div>
    <div class="mute num">{{ today()->toDateString() }} ({{ \App\Support\SchoolTime::timezone() }})</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Super Admin Actions Today</div>
    <div class="stat num" style="color:var(--warn)">{{ number_format($stats['super_admin_today']) }}</div>
    <div class="mute">Tracked individually per Super Admin</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Active Actors Today</div>
    <div class="stat num">{{ number_format($stats['unique_actors_today']) }}</div>
    <div class="mute">Distinct signed-in accounts</div>
  </div>
</div>

{{-- Quick Super Admin Inspector Chips --}}
@if ($superAdmins->isNotEmpty())
<div class="card" style="padding:.9rem 1.15rem">
  <div class="eyebrow" style="margin-bottom:.5rem">Super Admin Accounts — Quick Trace</div>
  <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center">
    <a class="btn sm {{ $filters['user_id'] === '' && $filters['role'] === 'super_admin' ? '' : 'sec' }}"
       href="{{ route('audit_logs.index', ['role' => 'super_admin']) }}">
      All Super Admins ({{ $superAdmins->count() }})
    </a>
    @foreach ($superAdmins as $idx => $sa)
      @php $isSelected = (string) $sa->id === $filters['user_id']; @endphp
      <a class="btn sm {{ $isSelected ? '' : 'sec' }}"
         href="{{ route('audit_logs.index', ['user_id' => $sa->id]) }}"
         title="{{ $sa->email }}">
        #{{ $sa->id }} {{ $sa->name }} ({{ $sa->email }})
      </a>
    @endforeach
  </div>
</div>
@endif

{{-- Filter Form --}}
<div class="card">
  <form method="get" action="{{ route('audit_logs.index') }}">
    <div class="form-grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:.75rem;align-items:end">
      <div>
        <label>Actor / Account</label>
        <select name="user_id">
          <option value="">All accounts</option>
          <option value="system" @selected($filters['user_id'] === 'system')>System / Unauthenticated</option>
          @foreach ($users as $u)
            @php $uRoles = $u->roles->pluck('name')->implode(', '); @endphp
            <option value="{{ $u->id }}" @selected($filters['user_id'] === (string) $u->id)>
              #{{ $u->id }} {{ $u->name }} ({{ $uRoles ?: 'no-role' }}) — {{ $u->email }}
            </option>
          @endforeach
        </select>
      </div>

      <div>
        <label>Role</label>
        <select name="role">
          <option value="">All roles</option>
          @foreach ($roles as $rName)
            <option value="{{ $rName }}" @selected($filters['role'] === $rName)>{{ $rName }}</option>
          @endforeach
        </select>
      </div>

      <div>
        <label>Event / Module</label>
        <select name="event">
          <option value="">All events</option>
          <optgroup label="Module groups">
            @foreach (['access.*' => 'Access & Admins (access.*)', 'settings.*' => 'Settings (settings.*)', 'academic_year.*' => 'Academic Years (academic_year.*)', 'attendance.*' => 'Attendance (attendance.*)', 'student.*' => 'Students (student.*)', 'teacher.*' => 'Staff & Teachers (teacher.*)', 'fees.*' => 'Fees & Billing (fees.*)', 'opening_due.*' => 'Opening Dues (opening_due.*)', 'admit_card_override.*' => 'Admit Overrides (admit_card_override.*)', 'results.*' => 'Exams & Results (results.*)', 'routines.*' => 'Routines (routines.*)', 'notice.*' => 'Notices (notice.*)', 'account.*' => 'My Account (account.*)', 'auth.*' => 'Login / Logout (auth.*)'] as $grpKey => $grpLabel)
              <option value="{{ $grpKey }}" @selected($filters['event'] === $grpKey)>{{ $grpLabel }}</option>
            @endforeach
          </optgroup>
          @if (!empty($events))
            <optgroup label="Recorded events">
              @foreach ($events as $ev)
                <option value="{{ $ev }}" @selected($filters['event'] === $ev)>{{ $ev }}</option>
              @endforeach
            </optgroup>
          @endif
        </select>
      </div>

      <div>
        <label>From date</label>
        <input type="date" name="from" value="{{ $filters['from'] }}">
      </div>

      <div>
        <label>To date</label>
        <input type="date" name="to" value="{{ $filters['to'] }}">
      </div>

      <div>
        <label>Search keyword / IP / ID</label>
        <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Name, email, event, IP, URL...">
      </div>
    </div>

    <div style="margin-top:.85rem;display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
      <button type="submit">Apply filters</button>
      @if (array_filter($filters))
        <a class="btn sec" href="{{ route('audit_logs.index') }}">Clear</a>
      @endif
      <span class="mute num" style="margin-left:auto">Showing {{ $logs->firstItem() ?? 0 }}–{{ $logs->lastItem() ?? 0 }} of {{ $logs->total() }} entries</span>
    </div>
  </form>
</div>

{{-- Audit Log Table --}}
<div class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Time</th>
          <th>Who Changed (Actor)</th>
          <th>Role</th>
          <th>Event &amp; Summary</th>
          <th>Target</th>
          <th>Route &amp; IP</th>
          <th>Details (Before &rarr; After)</th>
        </tr>
      </thead>
      <tbody>
      @forelse ($logs as $log)
        @php
          $actorName = $log->actor_name ?: ($log->user?->name ?? 'System / Guest');
          $actorEmail = $log->actor_email ?: ($log->user?->email ?? null);
          $actorRoles = $log->actor_roles ?: ($log->user ? $log->user->roles->pluck('name')->implode(', ') : '');
          $isSuper = str_contains((string) $actorRoles, 'super_admin');
          $isDestructive = str_contains($log->event, 'delete') || str_contains($log->event, 'destroy') || str_contains($log->event, 'failed') || str_contains($log->event, 'reject') || str_contains($log->event, 'revoke');
          $hasDiff = !empty($log->old_values) || !empty($log->new_values);
          $tzTime = $log->created_at ? $log->created_at->copy()->setTimezone(\App\Support\SchoolTime::timezone()) : null;
        @endphp
        <tr>
          <td class="num mute">#{{ $log->id }}</td>
          <td class="num" style="white-space:nowrap">
            @if ($tzTime)
              <div><strong>{{ \App\Support\SchoolTime::fmt($tzTime) }}</strong></div>
              <div class="mute" style="font-size:.78rem">{{ $tzTime->format('Y-m-d') }}</div>
            @else
              -
            @endif
          </td>
          <td>
            <div>
              @if ($log->user_id)
                <a href="{{ route('audit_logs.index', ['user_id' => $log->user_id]) }}" style="font-weight:600;text-decoration:none">
                  {{ $actorName }}
                </a>
                <span class="mute num" style="font-size:.76rem">(ID #{{ $log->user_id }})</span>
              @else
                <strong>{{ $actorName }}</strong>
              @endif
            </div>
            @if ($actorEmail)
              <div class="mute" style="font-size:.78rem">{{ $actorEmail }}</div>
            @endif
          </td>
          <td>
            @if ($actorRoles !== '')
              <span class="tag {{ $isSuper ? 'warn' : '' }}">{{ $actorRoles }}</span>
            @else
              <span class="mute">-</span>
            @endif
          </td>
          <td>
            <div>
              <span class="tag {{ $isDestructive ? 'bad' : 'ok' }}" style="font-family:monospace;font-size:.76rem">{{ $log->event }}</span>
            </div>
            @if ($log->description)
              <div style="font-size:.83rem;margin-top:.2rem">{{ $log->description }}</div>
            @endif
          </td>
          <td class="num" style="font-size:.82rem">
            {{ $log->targetLabel() }}
          </td>
          <td class="num" style="font-size:.78rem">
            @if ($log->method || $log->url)
              <div><code>{{ $log->method }} {{ $log->url }}</code></div>
            @endif
            <div class="mute">IP: {{ $log->ip_address ?: '-' }}</div>
          </td>
          <td style="min-width:230px">
            @if ($hasDiff)
              <details>
                <summary style="cursor:pointer;font-size:.82rem;font-weight:600;color:var(--accent, #0071e3)">
                  View changes
                  @if (!empty($log->old_values) && !empty($log->new_values))
                    (Before &amp; After)
                  @elseif (!empty($log->old_values))
                    (Previous data)
                  @else
                    (Submitted data)
                  @endif
                </summary>
                <div style="margin-top:.45rem;display:grid;gap:.4rem">
                  @if (!empty($log->old_values))
                    <div style="background:rgba(220,38,38,.07);border:1px solid rgba(220,38,38,.2);border-radius:8px;padding:.45rem .6rem">
                      <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:var(--bad);margin-bottom:.2rem">Before (Old)</div>
                      <pre style="margin:0;font-size:.75rem;white-space:pre-wrap;word-break:break-word">{{ json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                    </div>
                  @endif
                  @if (!empty($log->new_values))
                    <div style="background:rgba(22,163,74,.07);border:1px solid rgba(22,163,74,.2);border-radius:8px;padding:.45rem .6rem">
                      <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:var(--ok);margin-bottom:.2rem">After (New)</div>
                      <pre style="margin:0;font-size:.75rem;white-space:pre-wrap;word-break:break-word">{{ json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                    </div>
                  @endif
                </div>
              </details>
            @else
              <span class="mute" style="font-size:.8rem">No field payload</span>
            @endif
          </td>
        </tr>
      @empty
        <tr>
          <td colspan="8" class="mute">No audit log entries matched your filters.</td>
        </tr>
      @endforelse
      </tbody>
    </table>
  </div>

  @if ($logs->hasPages())
    <div style="margin-top:1rem">
      {{ $logs->links() }}
    </div>
  @endif
</div>
@endsection
