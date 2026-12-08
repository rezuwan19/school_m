@can('management.settings')
  @if (Route::has('admin.biometric.devices.index'))
    <a class="{{ request()->routeIs('admin.biometric.*', 'admin.attendance.shifts.*', 'admin.attendance.leaves.*') ? 'is-active' : '' }}" href="{{ route('admin.biometric.devices.index') }}">Biometric</a>
  @endif
@endcan
