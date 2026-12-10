@can('staff.manage')
  @if (Route::has('admin.backups.index'))
    <a class="{{ request()->routeIs('admin.backups.*') ? 'is-active' : '' }}" href="{{ route('admin.backups.index') }}">Backups</a>
  @endif
@endcan
