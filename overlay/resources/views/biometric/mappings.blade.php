@extends('layout')
@section('title', 'Teacher Biometric PIN Mappings')
@section('content')
<div class="page-head">
  <div>
    <h1>Teacher Biometric PIN Mappings</h1>
    <p class="page-head-sub">Map ZKTeco device User IDs (PINs) to teachers. Device-specific mappings override global mappings.</p>
  </div>
</div>

@include('biometric._subnav')

@if ($unmappedPins->isNotEmpty())
  <div class="card" style="border-left:4px solid #d97706;margin-bottom:1rem">
    <div class="card-header">
      <div>
        <span class="eyebrow">Action Needed</span>
        <h2>Unmapped Device PINs Detected</h2>
        <p class="mute" style="margin-top:.15rem">These PINs punched on a biometric device without a teacher mapping. Map them below to retroactively calculate attendance for all unmapped dates.</p>
      </div>
      <span class="tag warn num">{{ $unmappedPins->count() }} PIN(s)</span>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Device Serial</th>
            <th>Device PIN</th>
            <th>Punches</th>
            <th>First / Last Seen</th>
            <th>Map &amp; Process Retroactively</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($unmappedPins as $up)
            <tr>
              <td><span class="uid">{{ $up->serial_number }}</span></td>
              <td><strong>{{ $up->device_user_id }}</strong></td>
              <td class="num">{{ $up->punch_count }}</td>
              <td class="num" style="font-size:.8rem">{{ \App\Support\SchoolTime::fmtDateTime($up->first_seen, true) }} &rarr; {{ \App\Support\SchoolTime::fmtDateTime($up->last_seen, true) }}</td>
              <td>
                <form method="post" action="{{ route('admin.biometric.mappings.store') }}" class="row" style="gap:.35rem;margin:0;align-items:center">
                  @csrf
                  <input type="hidden" name="biometric_device_id" value="{{ $up->biometric_device_id }}">
                  <input type="hidden" name="device_user_id" value="{{ $up->device_user_id }}">
                  <input type="hidden" name="reprocess_retroactive" value="1">
                  <select name="teacher_id" required style="padding:.25rem .45rem;font-size:.82rem">
                    <option value="">Select Teacher...</option>
                    @foreach ($teachers as $t)
                      <option value="{{ $t->id }}">{{ $t->user->name ?? $t->employee_no }} ({{ $t->employee_no }})</option>
                    @endforeach
                  </select>
                  <button type="submit" class="sm">Map &amp; Process Retroactively</button>
                </form>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
@endif

@if ($conflicts->isNotEmpty())
  <div class="card inset-panel" style="margin-bottom:1rem;border-left:4px solid #2563eb">
    <strong>Cross-Scope Overrides Active ({{ $conflicts->count() }}):</strong>
    <span class="mute" style="font-size:.84rem">Device-specific mappings take strict priority over global mappings for the same PIN.</span>
  </div>
@endif

<div class="card" style="margin-bottom:1rem">
  <div class="card-header">
    <h2>Add PIN Mapping</h2>
  </div>
  <form method="post" action="{{ route('admin.biometric.mappings.store') }}" class="row">
    @csrf
    <div>
      <label for="map_scope">Scope (Global or Device-Specific)</label>
      <select id="map_scope" name="biometric_device_id" style="width:100%">
        <option value="">Global (All Devices)</option>
        @foreach ($devices as $d)
          <option value="{{ $d->id }}" @selected(old('biometric_device_id') == $d->id)>Device: {{ $d->name }} ({{ $d->serial_number }})</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="map_pin">Device User ID (PIN) *</label>
      <input id="map_pin" name="device_user_id" value="{{ old('device_user_id') }}" placeholder="e.g. 101" required style="width:100%">
    </div>
    <div>
      <label for="map_teacher">Teacher *</label>
      <select id="map_teacher" name="teacher_id" required style="width:100%">
        <option value="">Select Teacher...</option>
        @foreach ($teachers as $t)
          <option value="{{ $t->id }}" @selected(old('teacher_id') == $t->id)>{{ $t->user->name ?? $t->employee_no }} ({{ $t->employee_no }})</option>
        @endforeach
      </select>
    </div>
    <div style="display:flex;align-items:center;padding-top:1.3rem">
      <label class="check-label">
        <input type="checkbox" name="reprocess_retroactive" value="1" checked>
        <span>Process unmapped punches retroactively</span>
      </label>
    </div>
    <div class="fit" style="align-self:end">
      <button type="submit">+ Save Mapping</button>
    </div>
  </form>
</div>

<div class="card">
  <div class="card-header">
    <h2>Configured PIN Mappings</h2>
    <span class="tag num">{{ $mappings->count() }} mapping(s)</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Scope</th>
          <th>Device PIN</th>
          <th>Teacher</th>
          <th>Status</th>
          <th style="text-align:right">Actions</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($mappings as $m)
          <tr>
            <td>
              @if ($m->biometric_device_id)
                <span class="tag warn">Device: {{ $m->device->name ?? ('#' . $m->biometric_device_id) }}</span>
              @else
                <span class="tag ok">Global</span>
              @endif
            </td>
            <td><span class="uid">{{ $m->device_user_id }}</span></td>
            <td><strong>{{ $m->teacher->user->name ?? '-' }}</strong> <span class="mute">({{ $m->teacher->employee_no ?? '' }})</span></td>
            <td><span class="tag {{ $m->is_active ? 'ok' : 'bad' }}">{{ $m->is_active ? 'Active' : 'Inactive' }}</span></td>
            <td style="text-align:right">
              <form method="post" action="{{ route('admin.biometric.mappings.destroy', $m->id) }}" class="inline">
                @csrf @method('DELETE')
                <button type="submit" class="bad-soft sm">Remove</button>
              </form>
            </td>
          </tr>
        @empty
          <tr><td colspan="5" class="mute">No biometric PIN mappings configured yet.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
