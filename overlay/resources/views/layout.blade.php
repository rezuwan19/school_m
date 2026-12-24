<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'School SMS')</title>
<link rel="stylesheet" href="{{ asset('css/apple-ui.css') }}">
@stack('head')
</head>
<body>
<div class="app-shell">
  <header class="topbar">
    <div class="topbar-inner">
      <a class="brand" href="{{ route('dashboard') }}">
        <span class="brand-mark" aria-hidden="true">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 2 8l10 5 10-5-10-5Z"/><path d="M6 10.5V16c0 1.8 2.7 3 6 3s6-1.2 6-3v-5.5"/></svg>
        </span>
        <span>{{ \App\Models\Setting::get('school.name', 'School SMS') }}</span>
      </a>
      @auth
      @php
        $navUser = auth()->user();
        $navStaff = $navUser?->teacher;
        $navIsLead = $navUser?->hasAnyRole(['super_admin', 'principal', 'head_teacher']) ?? false;
        $navCanUseIdScan = $navUser && ($navUser->can('attendance.scan') || $navIsLead || $navUser->hasRole('accountant'));
        $navCanSeeClassReport = $navUser && $navUser->can('attendance.view') && ($navIsLead || ($navStaff && ($navStaff->can_take_all_attendance || $navStaff->sectionsHeaded()->exists())));
      @endphp
      <nav class="nav-links" aria-label="Primary navigation">
        @if ($navCanUseIdScan && $navUser->can('scan.use'))<a class="{{ request()->routeIs('scan*') ? 'is-active' : '' }}" href="{{ route('scan') }}"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M4 17v2a1 1 0 0 0 1 1h2M17 20h2a1 1 0 0 0 1-1v-2M7 12h10"/></svg>Scan</a>@endif
        @can('attendance.scan')<a class="{{ request()->routeIs('attendance.kiosk') ? 'is-active' : '' }}" href="{{ route('attendance.kiosk') }}"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12.75 11.25 15 15 9.75"/><circle cx="12" cy="12" r="9"/></svg>Attendance scan</a>@endcan
        @if ($navStaff && Route::has('attendance.mine'))<a class="{{ request()->routeIs('attendance.mine') ? 'is-active' : '' }}" href="{{ route('attendance.mine') }}">My attendance</a>@endif
        @if ($navStaff && Route::has('my_profile.edit'))<a class="{{ request()->routeIs('my_profile.*') ? 'is-active' : '' }}" href="{{ route('my_profile.edit') }}">My profile</a>@endif
        @if ($navCanSeeClassReport)<a class="{{ request()->routeIs('attendance.report') ? 'is-active' : '' }}" href="{{ route('attendance.report') }}"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>Attendance report</a>@endif
        @if (Route::has('attendance.print.index'))
          @can('attendance.print')<a class="{{ request()->routeIs('attendance.print.*') ? 'is-active' : '' }}" href="{{ route('attendance.print.index') }}">Attendance PDF</a>@endcan
        @endif
        @if (auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']))
          <a class="{{ request()->routeIs('attendance.visual') ? 'is-active' : '' }}" href="{{ route('attendance.visual') }}">Visual attendance</a>
          @if (Route::has('alerts.index'))
            <a class="{{ request()->routeIs('alerts.*') ? 'is-active' : '' }}" href="{{ route('alerts.index') }}">Alert board</a>
          @endif
        @endif
        @can('students.view')<a class="{{ request()->routeIs('students.*') ? 'is-active' : '' }}" href="{{ route('students.index') }}">Students</a>@endcan
        @can('results.marks')<a class="{{ request()->routeIs('results.*') ? 'is-active' : '' }}" href="{{ route('results.index') }}">Exam &amp; Results</a>@endcan
        @if (Route::has('routines.index'))
          <a class="{{ request()->routeIs('routines.*') ? 'is-active' : '' }}" href="{{ route('routines.index') }}">Routines</a>
        @endif
        @can('teachers.manage')<a class="{{ request()->routeIs('teachers.*') ? 'is-active' : '' }}" href="{{ route('teachers.index') }}">Staff</a>@endcan
        @can('fees.invoice')<a class="{{ request()->routeIs('fees.index', 'fees.structure*', 'fees.generate*', 'fees.dues', 'fees.collection') ? 'is-active' : '' }}" href="{{ route('fees.index') }}">Fees</a>@endcan
        @if (Route::has('fees.approvals') && (auth()->user()?->can('fees.collect') || auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher'])))
          <a class="{{ request()->routeIs('fees.approvals*') ? 'is-active' : '' }}" href="{{ route('fees.approvals') }}">Approvals</a>
        @endif
        @if (Route::has('admit_cards.index'))
          <a class="{{ request()->routeIs('admit_cards.*') ? 'is-active' : '' }}" href="{{ route('admit_cards.index') }}">Admit cards</a>
        @endif
        @can('management.settings')<a class="{{ request()->routeIs('settings.*') ? 'is-active' : '' }}" href="{{ route('settings.edit') }}">Settings</a>@endcan
        @can('staff.manage')<a class="{{ request()->routeIs('access.*') ? 'is-active' : '' }}" href="{{ route('access.index') }}">Access</a>@endcan
        @if (Route::has('audit_logs.index'))
          @can('staff.manage')<a class="{{ request()->routeIs('audit_logs.*') ? 'is-active' : '' }}" href="{{ route('audit_logs.index') }}">Audit logs</a>@endcan
        @endif
        @can('staff.manage')<a class="{{ request()->routeIs('update.*') ? 'is-active' : '' }}" href="{{ route('update.index') }}">Update</a>@endcan
        @foreach (glob(resource_path('views/nav/*.blade.php')) ?: [] as $navFile)
          @include('nav.' . basename($navFile, '.blade.php'))
        @endforeach
      </nav>
      <div class="topbar-user">
        <a class="user-chip" href="{{ Route::has('account.edit') ? route('account.edit') : '#' }}" title="My Account & Password" style="text-decoration:none;color:inherit">
          <span class="user-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
          <span>{{ auth()->user()->name }}</span>
        </a>
        @if (Route::has('account.edit'))
          <a class="btn sec sm" href="{{ route('account.edit') }}#change-password">Password</a>
        @endif
        <form method="post" action="{{ route('logout') }}" class="inline logout-form">@csrf<button class="sec sm">Log out</button></form>
        <button type="button" id="navToggle" class="nav-toggle" aria-label="Open menu" aria-expanded="false" aria-controls="mobileDrawer">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
      </div>
      @endauth
    </div>
  </header>

  <main>
    @if (session('status'))
      <div class="ok" role="status" data-toast>
        <span>{{ session('status') }}</span>
        <button type="button" class="toast-close" aria-label="Dismiss">&times;</button>
      </div>
    @endif
    @if ($errors->any())
      <div class="err" role="alert" data-toast>
        <div>@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
        <button type="button" class="toast-close" aria-label="Dismiss">&times;</button>
      </div>
    @endif
    @yield('content')
  </main>

  <footer class="app-footer">School SMS v{{ trim((string) @file_get_contents(base_path('VERSION'))) }} &middot; {{ \App\Support\SchoolTime::timezone() }} ({{ now()->format('P') }}) &middot; {{ \App\Support\SchoolTime::fmt(now()) }}</footer>
</div>

<div id="sheetBackdrop" class="sheet-backdrop" data-open="false"></div>

@auth
<aside id="mobileDrawer" class="drawer-sheet" data-open="false" aria-label="Menu">
  <div class="drawer-head">
    <span class="eyebrow">Navigation</span>
    <button type="button" id="drawerClose" class="sec sm" aria-label="Close menu">Done</button>
  </div>
  <nav class="drawer-nav">
    <a class="{{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}">Dashboard</a>
    @if ($navCanUseIdScan && $navUser->can('scan.use'))<a class="{{ request()->routeIs('scan*') ? 'is-active' : '' }}" href="{{ route('scan') }}">Scan</a>@endif
    @can('attendance.scan')<a class="{{ request()->routeIs('attendance.kiosk') ? 'is-active' : '' }}" href="{{ route('attendance.kiosk') }}">Attendance scan</a>@endcan
    @if ($navStaff && Route::has('attendance.mine'))<a class="{{ request()->routeIs('attendance.mine') ? 'is-active' : '' }}" href="{{ route('attendance.mine') }}">My attendance</a>@endif
    @if ($navStaff && Route::has('my_profile.edit'))<a class="{{ request()->routeIs('my_profile.*') ? 'is-active' : '' }}" href="{{ route('my_profile.edit') }}">My profile</a>@endif
    @if ($navCanSeeClassReport)<a class="{{ request()->routeIs('attendance.report') ? 'is-active' : '' }}" href="{{ route('attendance.report') }}">Attendance report</a>@endif
    @if (Route::has('attendance.print.index'))
      @can('attendance.print')<a class="{{ request()->routeIs('attendance.print.*') ? 'is-active' : '' }}" href="{{ route('attendance.print.index') }}">Attendance PDF</a>@endcan
    @endif
    @if (auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']))
      <a class="{{ request()->routeIs('attendance.visual') ? 'is-active' : '' }}" href="{{ route('attendance.visual') }}">Visual attendance</a>
      @if (Route::has('alerts.index'))
        <a class="{{ request()->routeIs('alerts.*') ? 'is-active' : '' }}" href="{{ route('alerts.index') }}">Alert board</a>
      @endif
    @endif
    @can('students.view')<a class="{{ request()->routeIs('students.*') ? 'is-active' : '' }}" href="{{ route('students.index') }}">Students</a>@endcan
    @can('results.marks')<a class="{{ request()->routeIs('results.*') ? 'is-active' : '' }}" href="{{ route('results.index') }}">Exam &amp; Results</a>@endcan
    @if (Route::has('routines.index'))
      <a class="{{ request()->routeIs('routines.*') ? 'is-active' : '' }}" href="{{ route('routines.index') }}">Routines</a>
    @endif
    @can('teachers.manage')<a class="{{ request()->routeIs('teachers.*') ? 'is-active' : '' }}" href="{{ route('teachers.index') }}">Staff</a>@endcan
    @can('fees.invoice')<a class="{{ request()->routeIs('fees.index', 'fees.structure*', 'fees.generate*', 'fees.dues', 'fees.collection') ? 'is-active' : '' }}" href="{{ route('fees.index') }}">Fees</a>@endcan
    @if (Route::has('fees.approvals') && (auth()->user()?->can('fees.collect') || auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher'])))
      <a class="{{ request()->routeIs('fees.approvals*') ? 'is-active' : '' }}" href="{{ route('fees.approvals') }}">Approvals</a>
    @endif
    @if (Route::has('admit_cards.index'))
      <a class="{{ request()->routeIs('admit_cards.*') ? 'is-active' : '' }}" href="{{ route('admit_cards.index') }}">Admit cards</a>
    @endif
    @can('management.settings')<a class="{{ request()->routeIs('settings.*') ? 'is-active' : '' }}" href="{{ route('settings.edit') }}">Settings</a>@endcan
    @can('staff.manage')<a class="{{ request()->routeIs('access.*') ? 'is-active' : '' }}" href="{{ route('access.index') }}">Access control</a>@endcan
    @if (Route::has('audit_logs.index'))
      @can('staff.manage')<a class="{{ request()->routeIs('audit_logs.*') ? 'is-active' : '' }}" href="{{ route('audit_logs.index') }}">Audit logs</a>@endcan
    @endif
    @can('staff.manage')<a class="{{ request()->routeIs('update.*') ? 'is-active' : '' }}" href="{{ route('update.index') }}">Update</a>@endcan
    @if (Route::has('account.edit'))
      <a class="{{ request()->routeIs('account.*') ? 'is-active' : '' }}" href="{{ route('account.edit') }}">My Account &amp; Password</a>
    @endif
    @foreach (glob(resource_path('views/nav/*.blade.php')) ?: [] as $navFile)
      @include('nav.' . basename($navFile, '.blade.php'))
    @endforeach
  </nav>
  <div class="drawer-foot">
    <a class="mute" href="{{ Route::has('account.edit') ? route('account.edit') : '#' }}" style="text-decoration:none">{{ auth()->user()->name }} (Account)</a>
    <form method="post" action="{{ route('logout') }}" class="inline">@csrf<button class="sec sm">Log out</button></form>
  </div>
</aside>
@endauth

<div id="confirmSheet" class="confirm-sheet" data-open="false" role="dialog" aria-modal="true" aria-labelledby="confirmTitle">
  <div class="confirm-dialog">
    <h2 id="confirmTitle" data-confirm-title>Confirm action</h2>
    <p class="mute" data-confirm-msg>Are you sure?</p>
    <div class="confirm-actions">
      <button type="button" class="sec" data-confirm-cancel>Cancel</button>
      <button type="button" class="bad" data-confirm-ok>Confirm</button>
    </div>
  </div>
</div>

<script src="{{ asset('js/apple-ui.js') }}"></script>
@stack('scripts')
</body>
</html>
